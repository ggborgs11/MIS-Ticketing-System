<?php
require __DIR__.'/config/bootstrap.php';
$page=$_GET['page']??'dashboard';
if ($_SERVER['REQUEST_METHOD']==='POST') verify_csrf();

if ($page==='login') {
    $error='';
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        $s=$pdo->prepare('SELECT u.*,d.name department FROM users u LEFT JOIN departments d ON d.id=u.department_id WHERE username=? AND is_active=1');
        $s->execute([trim($_POST['username']??'')]); $u=$s->fetch();
        if ($u && password_verify($_POST['password']??'', $u['password_hash'])) {
            session_regenerate_id(true); unset($u['password_hash']); $_SESSION['user']=$u; redirect('index.php');
        } $error='Invalid username or password.';
    }
    layout_header('Login'); echo '<section class="auth"><h1>Welcome back</h1>'.($error?'<p class="error">'.e($error).'</p>':'').'<form method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><label>Username<input name="username" required></label><label>Password<input type="password" name="password" required></label><button>Sign in</button></form><p>New here? <a href="index.php?page=register">Create an account</a></p></section>'; layout_footer(); exit;
}
if ($page==='register') {
    $error='';
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        $name=trim($_POST['full_name']??''); $username=trim($_POST['username']??''); $email=trim($_POST['email']??''); $dept=(int)($_POST['department_id']??0); $pw=$_POST['password']??'';
        if (!$name || !$username || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($pw)<10 || !$dept) $error='Complete all fields with a valid email address. Password must be at least 10 characters.';
        else { try { $s=$pdo->prepare("INSERT INTO users (full_name,username,email,password_hash,department_id,role,is_active) VALUES (?,?,?,?,?, 'end_user',1)"); $s->execute([$name,$username,$email,password_hash($pw,PASSWORD_DEFAULT),$dept]); redirect('index.php?page=login&registered=1'); } catch(PDOException $e) { $error='Username is already taken.'; } }
    }
    layout_header('Register'); echo '<section class="auth"><h1>Create account</h1>'.($error?'<p class="error">'.e($error).'</p>':'').'<form method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><label>Full name<input name="full_name" required></label><label>Username<input name="username" required></label><label>Email address<input type="email" name="email" required autocomplete="email"></label><label>Department<select name="department_id" required><option value="">Choose department</option>';
    foreach(get_departments($pdo) as $d) echo '<option value="'.$d['id'].'">'.e($d['name']).'</option>';
    echo '</select></label><label>Password<input type="password" name="password" minlength="10" required></label><button>Create account</button></form></section>'; layout_footer(); exit;
}
if ($page==='logout') { session_destroy(); redirect('index.php?page=login'); }
require_login(); $me=user(); $role=$me['role'];
require __DIR__.'/includes/parts_workflow.php';

if ($page==='push_subscribe' && $_SERVER['REQUEST_METHOD']==='POST') {
    header('Content-Type: application/json; charset=utf-8');
    $endpoint=trim($_POST['endpoint']??''); $p256dh=trim($_POST['p256dh']??''); $auth=trim($_POST['auth']??'');
    if (!filter_var($endpoint,FILTER_VALIDATE_URL) || !str_starts_with($endpoint,'https://') || $p256dh==='' || $auth==='') {
        http_response_code(400); echo json_encode(['ok'=>false,'error'=>'Invalid subscription data.']); exit;
    }
    $hash=hash('sha256',$endpoint);
    $s=$pdo->prepare('INSERT INTO push_subscriptions (user_id,endpoint,endpoint_hash,p256dh,auth) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id),p256dh=VALUES(p256dh),auth=VALUES(auth)');
    $s->execute([(int)$me['id'],$endpoint,$hash,$p256dh,$auth]);
    echo json_encode(['ok'=>true]); exit;
}


if ($page==='create_ticket' && $_SERVER['REQUEST_METHOD']==='POST') {
    $title=trim($_POST['title']??''); $description=trim($_POST['description']??''); $priority=$_POST['priority']??'normal';
    if ($title!=='' && $description!=='' && in_array($priority,['low','normal','high','urgent'],true)) {
        $s=$pdo->prepare("INSERT INTO tickets (requester_id,department_id,title,description,priority,status) VALUES (?,?,?,?,?,'pending_department')");
        $s->execute([$me['id'],$me['department_id'],$title,$description,$priority]); $id=(int)$pdo->lastInsertId();
        notify_role($pdo,'department_head',(int)$me['department_id'],$id,'New department ticket',ticket_ref($id).' requires your review.');
        redirect('index.php?page=ticket&id='.$id);
    }
    redirect('index.php?page=new_ticket&error=1');
}
if ($page==='decision' && $_SERVER['REQUEST_METHOD']==='POST') {
    $id=(int)($_POST['ticket_id']??0); $action=$_POST['action']??''; $remark=trim($_POST['remark']??'');
    $s=$pdo->prepare('SELECT * FROM tickets WHERE id=?'); $s->execute([$id]); $t=$s->fetch();
    $stages=['department_head'=>['pending_department','pending_admin'],'admin'=>['pending_admin','pending_final'],'final_approval'=>['pending_final','pending_it']];
    if (!$t) { http_response_code(404); exit('Ticket not found.'); }
    if (isset($stages[$role]) && $t['status']===$stages[$role][0] && ($role!=='department_head' || (int)$t['department_id']===(int)$me['department_id'])) {
        if ($action==='approve') {
            $next=$stages[$role][1]; $pdo->prepare('UPDATE tickets SET status=? WHERE id=?')->execute([$next,$id]);
            $pdo->prepare('INSERT INTO ticket_history (ticket_id,user_id,action,remarks,from_status,to_status) VALUES (?,?,?,?,?,?)')->execute([$id,$me['id'],'approved',$remark,$t['status'],$next]);
            notify_user($pdo,(int)$t['requester_id'],$id,'Ticket approved',ticket_ref($id).' was approved by '.status_label($role).'.');
            $nextRole=['pending_admin'=>'admin','pending_final'=>'final_approval','pending_it'=>'it'][$next];
            notify_role($pdo,$nextRole,$nextRole==='admin'||$nextRole==='final_approval'?null:null,$id,'Ticket awaiting your action',ticket_ref($id).' is ready for review.');
        } elseif ($action==='reject' && $remark!=='') {
            $pdo->prepare("UPDATE tickets SET status='rejected' WHERE id=?")->execute([$id]);
            $pdo->prepare('INSERT INTO ticket_history (ticket_id,user_id,action,remarks,from_status,to_status) VALUES (?,?,?,?,?,?)')->execute([$id,$me['id'],'rejected',$remark,$t['status'],'rejected']);
            notify_user($pdo,(int)$t['requester_id'],$id,'Ticket rejected',ticket_ref($id).' was rejected: '.$remark);
        }
    }
    redirect('index.php?page=ticket&id='.$id);
}
if ($page==='it_update' && $_SERVER['REQUEST_METHOD']==='POST') {
    require_role(['it']); $id=(int)$_POST['ticket_id']; $status=$_POST['status']??'in_progress'; $note=trim($_POST['note']??'');
    if (in_array($status,['in_progress','closed'],true)) {
        $s=$pdo->prepare('SELECT * FROM tickets WHERE id=? AND status IN (\'pending_it\',\'in_progress\')'); $s->execute([$id]); $t=$s->fetch();
        if ($t) { $pdo->prepare('UPDATE tickets SET status=?,closed_at='.($status==='closed'?'NOW()':'NULL').' WHERE id=?')->execute([$status,$id]); $pdo->prepare('INSERT INTO ticket_history (ticket_id,user_id,action,remarks,from_status,to_status) VALUES (?,?,?,?,?,?)')->execute([$id,$me['id'],$status,$note,$t['status'],$status]); notify_user($pdo,(int)$t['requester_id'],'$id'=== ''?0:$id,'Ticket update',ticket_ref($id).' status: '.status_label($status)); }
    }
    redirect('index.php?page=ticket&id='.$id);
}
if ($page==='read_notification') { $id=(int)($_GET['id']??0); $pdo->prepare('UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?')->execute([$id,$me['id']]); redirect('index.php?page=notifications'); }

if ($page==='users') {
    require_role(['superuser']);
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        $id=(int)($_POST['id']??0); $newRole=$_POST['role']??'end_user'; $dept=(int)($_POST['department_id']??0); $email=trim($_POST['email']??''); $active=isset($_POST['active'])?1:0;
        $allowed=['end_user','department_head','admin','final_approval','it','superuser'];
        if (($email==='' || filter_var($email,FILTER_VALIDATE_EMAIL)) && $id>0) { if ($id===(int)$me['id']) $pdo->prepare('UPDATE users SET email=? WHERE id=?')->execute([$email!==''?$email:null,$id]); elseif (in_array($newRole,$allowed,true)) $pdo->prepare('UPDATE users SET email=?,role=?,department_id=?,is_active=? WHERE id=?')->execute([$email!==''?$email:null,$newRole,$dept?:null,$active,$id]); }
    }
    layout_header('User management'); echo '<h1>User management</h1><div class="panel"><table><tr><th>Name</th><th>Username</th><th>Email address</th><th>Role / department</th><th>Save</th></tr>';
    foreach($pdo->query('SELECT * FROM users ORDER BY full_name') as $u) { echo '<tr><form method="post"><td>'.e($u['full_name']).'</td><td>'.e($u['username']).'</td><td><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="id" value="'.$u['id'].'"><select name="role">'; foreach(['end_user','department_head','admin','final_approval','it','superuser'] as $r) echo '<option '.($u['role']===$r?'selected':'').' value="'.$r.'">'.$r.'</option>'; echo '</select><select name="department_id"><option value="">No department</option>'; foreach(get_departments($pdo) as $d) echo '<option value="'.$d['id'].'" '.($u['department_id']==$d['id']?'selected':'').'>'.e($d['name']).'</option>'; echo '</select></td><td><label><input type="checkbox" name="active" '.($u['is_active']?'checked':'').'> Active</label><button class="small">Save</button></td></form></tr>'; }
    echo '</table></div>'; layout_footer(); exit;
}
if ($page==='new_ticket') {
    layout_header('New ticket'); echo '<h1>Create a ticket</h1><form class="panel form" method="post" action="index.php?page=create_ticket"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><label>Subject<input name="title" required maxlength="180"></label><label>Description<textarea name="description" required rows="6"></textarea></label><label>Priority<select name="priority"><option>low</option><option selected>normal</option><option>high</option><option>urgent</option></select></label><button>Submit ticket</button></form>'; layout_footer(); exit;
}
if ($page==='ticket') {
    $id=(int)($_GET['id']??0); $s=$pdo->prepare('SELECT t.*,u.full_name requester,d.name department FROM tickets t JOIN users u ON u.id=t.requester_id LEFT JOIN departments d ON d.id=t.department_id WHERE t.id=?'); $s->execute([$id]); $t=$s->fetch();
    if (!$t) { http_response_code(404); exit('Not found'); }
    $canSee=$role==='superuser'||$role==='admin'||$role==='final_approval'||$role==='it'||(int)$t['requester_id']===(int)$me['id']||($role==='department_head'&&(int)$t['department_id']===(int)$me['department_id']);
    if (!$canSee) { http_response_code(403); exit('Forbidden'); }
    layout_header(ticket_ref($id)); echo '<h1>'.e(ticket_ref($id)).' · '.e($t['title']).'</h1><div class="panel"><p><b>Requester:</b> '.e($t['requester']).' &nbsp; <b>Department:</b> '.e($t['department']).'</p><p><b>Status:</b> '.e(status_label($t['status'])).' &nbsp; <b>Priority:</b> '.e($t['priority']).'</p><p>'.nl2br(e($t['description'])).'</p>';
    if (($role==='department_head' && $t['status']==='pending_department' && (int)$t['department_id']===(int)$me['department_id']) || ($role==='admin'&&$t['status']==='pending_admin') || ($role==='final_approval'&&$t['status']==='pending_final')) {
        echo '<form method="post" action="index.php?page=decision" class="form"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="ticket_id" value="'.$id.'"><label>Remarks (required for rejection)<textarea name="remark"></textarea></label><button name="action" value="approve">Approve</button><button class="danger" name="action" value="reject">Reject</button></form>';
    }
    if ($role==='it' && in_array($t['status'],['pending_it','in_progress'],true)) echo '<form method="post" action="index.php?page=it_update" class="form"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="ticket_id" value="'.$id.'"><label>Update<select name="status"><option value="in_progress">In progress</option><option value="closed">Closed</option></select></label><label>Work notes<textarea name="note"></textarea></label><button>Save update</button></form>';
    echo '</div>'; render_parts_panel($pdo,$t,$me); echo '<h2>History</h2><div class="panel"><table><tr><th>Date</th><th>Action</th><th>Remarks</th></tr>';
    $h=$pdo->prepare('SELECT h.*,u.full_name FROM ticket_history h JOIN users u ON u.id=h.user_id WHERE ticket_id=? ORDER BY h.created_at DESC'); $h->execute([$id]); foreach($h as $x) echo '<tr><td>'.e($x['created_at']).'</td><td>'.e($x['action']).' · '.e($x['full_name']).'</td><td>'.e($x['remarks']).'</td></tr>';
    echo '</table></div>'; layout_footer(); exit;
}
if ($page==='notifications') {
    layout_header('Notifications'); echo '<h1>Notifications</h1><div class="panel"><table><tr><th>Notification</th><th>Received</th><th>State</th></tr>';
    $s=$pdo->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 200'); $s->execute([$me['id']]);
    foreach($s as $n) echo '<tr><td><a href="index.php?page=read_notification&id='.$n['id'].'">'.e($n['title']).'</a><br>'.e($n['message']).'</td><td>'.e($n['created_at']).'</td><td>'.($n['is_read']?'Read':'<b>Unread</b>').'</td></tr>';
    echo '</table></div>'; layout_footer(); exit;
}
if ($page==='reports') {
    $from=$_GET['from']??date('Y-m-01'); $to=$_GET['to']??date('Y-m-d'); $dept=(int)($_GET['department_id']??0);
    $sql='SELECT t.*,u.full_name requester,d.name department FROM tickets t JOIN users u ON u.id=t.requester_id LEFT JOIN departments d ON d.id=t.department_id WHERE DATE(t.created_at) BETWEEN ? AND ?'; $args=[$from,$to];
    if ($dept) { $sql.=' AND t.department_id=?'; $args[]=$dept; }
    if ($role==='end_user') { $sql.=' AND t.requester_id=?'; $args[]=$me['id']; }
    if ($role==='department_head') { $sql.=' AND t.department_id=?'; $args[]=$me['department_id']; }
    $sql.=' ORDER BY t.created_at DESC'; $s=$pdo->prepare($sql); $s->execute($args);
    layout_header('History and reports'); echo '<h1>Ticket history / reports</h1><form class="filters" method="get"><input type="hidden" name="page" value="reports"><label>From<input type="date" name="from" value="'.e($from).'"></label><label>To<input type="date" name="to" value="'.e($to).'"></label><label>Department<select name="department_id"><option value="0">All</option>'; foreach(get_departments($pdo) as $d) echo '<option value="'.$d['id'].'" '.($dept===$d['id']?'selected':'').'>'.e($d['name']).'</option>'; echo '</select></label><button>Filter</button><button type="button" onclick="window.print()">Print</button></form><div class="panel"><table><tr><th>Reference</th><th>Subject</th><th>Requester</th><th>Department</th><th>Status</th><th>Date</th></tr>';
    foreach($s as $t) echo '<tr><td><a href="index.php?page=ticket&id='.$t['id'].'">'.e(ticket_ref((int)$t['id'])).'</a></td><td>'.e($t['title']).'</td><td>'.e($t['requester']).'</td><td>'.e($t['department']).'</td><td>'.e(status_label($t['status'])).'</td><td>'.e($t['created_at']).'</td></tr>';
    echo '</table></div>'; layout_footer(); exit;
}

layout_header('Dashboard');
echo '<div class="hero"><div><p class="eyebrow">WORKFLOW OVERVIEW</p><h1>Hello, '.e($me['full_name']).'</h1><p>Track requests, approvals and IT work in one place.</p></div><a class="button" href="index.php?page=new_ticket">＋ New ticket</a></div>';
$counts=$pdo->prepare('SELECT status,COUNT(*) total FROM tickets WHERE 1=1'.($role==='end_user'?' AND requester_id=?':($role==='department_head'?' AND department_id=?':'')).' GROUP BY status');
$args=$role==='end_user'?[$me['id']]:($role==='department_head'?[$me['department_id']]:[]); $counts->execute($args);
echo '<div class="stats">'; foreach($counts as $c) echo '<div class="stat"><span>'.e(status_label($c['status'])).'</span><strong>'.(int)$c['total'].'</strong></div>'; echo '</div>';
$where='1=1'; $args=[];
if ($role==='end_user') { $where.=' AND t.requester_id=?'; $args[]=$me['id']; }
elseif ($role==='department_head') { $where.=' AND t.department_id=?'; $args[]=$me['department_id']; }
elseif ($role==='admin') $where.=" AND t.status IN ('pending_admin','pending_parts_admin','pending_parts_fulfilment')";
elseif ($role==='final_approval') $where.=" AND t.status IN ('pending_final','pending_parts_final')";
elseif ($role==='it') $where.=" AND t.status IN ('pending_it','in_progress')";
elseif ($role==='department_head') $where.=" AND t.status='pending_department'";
$sql='SELECT t.*,u.full_name requester,d.name department FROM tickets t JOIN users u ON u.id=t.requester_id LEFT JOIN departments d ON d.id=t.department_id WHERE '.$where.' ORDER BY t.created_at DESC LIMIT 100';
$s=$pdo->prepare($sql); $s->execute($args);
echo '<h2>'.(in_array($role,['admin','final_approval','it'])?'Your work queue':'Department / personal tickets').'</h2><div class="panel"><table><tr><th>Reference</th><th>Subject</th><th>Requester</th><th>Department</th><th>Status</th><th>Created</th></tr>';
foreach($s as $t) echo '<tr><td><a href="index.php?page=ticket&id='.$t['id'].'">'.e(ticket_ref((int)$t['id'])).'</a></td><td>'.e($t['title']).'</td><td>'.e($t['requester']).'</td><td>'.e($t['department']).'</td><td><span class="pill">'.e(status_label($t['status'])).'</span></td><td>'.e($t['created_at']).'</td></tr>';
echo '</table></div>'; layout_footer();
