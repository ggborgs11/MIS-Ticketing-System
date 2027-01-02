<?php
require __DIR__.'/config/bootstrap.php';
$page=$_GET['page']??'dashboard';
if ($_SERVER['REQUEST_METHOD']==='POST') verify_csrf();

if ($page==='login') {
    if (!empty($config['ypc_sso_enabled'])) {
        $portal=rtrim((string)($config['ypc_portal_url']??''),'/');
        if (!preg_match('~^https://~i',$portal)) { http_response_code(500); exit('YPC Portal HTTPS URL is not configured.'); }
        redirect($portal.'/auth.php?action=login&next=mis');
    }
    $error='';
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        $s=$pdo->prepare('SELECT u.*,d.name department FROM users u LEFT JOIN departments d ON d.id=u.department_id WHERE username=? AND is_active=1');
        $s->execute([trim($_POST['username']??'')]); $u=$s->fetch();
        if ($u && password_verify($_POST['password']??'', $u['password_hash'])) {
            session_regenerate_id(true); unset($u['password_hash']); $_SESSION['user']=$u; redirect('index.php');
        } $error='Invalid username or password.';
    }
    layout_header('Login'); echo '<section class="auth"><h1>Welcome to YPC IT HELPDESK</h1>'.($error?'<p class="error">'.e($error).'</p>':'').'<form method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><label>Username<input name="username" required></label><label>Password<input type="password" name="password" required></label><button>Sign in</button></form><p>New here? <a href="index.php?page=register">Create an account</a></p></section>'; layout_footer(); exit;
}
if ($page==='register') {
    if (!empty($config['ypc_sso_enabled'])) { http_response_code(403); exit('Registration is managed centrally by YPC IT. Please contact IT.'); }
    $error='';
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        $name=trim($_POST['full_name']??''); $username=trim($_POST['username']??''); $dept=(int)($_POST['department_id']??0); $pw=$_POST['password']??'';
        if (!$name || !$username || strlen($pw)<10 || !$dept) $error='Complete all fields. Password must be at least 10 characters.';
        else { try { $s=$pdo->prepare("INSERT INTO users (full_name,username,password_hash,department_id,role,is_active) VALUES (?,?,?,?,'end_user',1)"); $s->execute([$name,$username,password_hash($pw,PASSWORD_DEFAULT),$dept]); redirect('index.php?page=login&registered=1'); } catch(PDOException $e) { $error='Username is already taken.'; } }
    }
    layout_header('Register'); echo '<section class="auth"><h1>Create account</h1>'.($error?'<p class="error">'.e($error).'</p>':'').'<form method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><label>Full name<input name="full_name" required></label><label>Username<input name="username" required></label><label>Department<select name="department_id" required><option value="">Choose department</option>';
    foreach(get_departments($pdo) as $d) echo '<option value="'.$d['id'].'">'.e($d['name']).'</option>';
    echo '</select></label><label>Password<input type="password" name="password" minlength="10" required></label><button>Create account</button></form></section>'; layout_footer(); exit;
}
if ($page==='logout') { session_destroy(); redirect('index.php?page=login'); }
require_login();
if (!empty($config['ypc_sso_enabled']) && ($_SESSION['auth_source']??'')!=='ypc_sso') {
    $_SESSION=[]; session_destroy();
    $portal=rtrim((string)($config['ypc_portal_url']??''),'/');
    redirect($portal.'/auth.php?action=login&next=mis');
}
$me=user(); $role=$me['role'];
require __DIR__.'/includes/parts_workflow.php';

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
    if (isset($stages[$role]) && $t['status']===$stages[$role][0] && ($role!=='department_head' || is_department_approver($pdo,(int)$me['id'],(int)$t['department_id']))) {
        if ($action==='approve') {
            $next=$stages[$role][1]; $pdo->prepare('UPDATE tickets SET status=? WHERE id=?')->execute([$next,$id]);
            $pdo->prepare('INSERT INTO ticket_history (ticket_id,user_id,action,remarks,from_status,to_status) VALUES (?,?,?,?,?,?)')->execute([$id,$me['id'],'approved',$remark,$t['status'],$next]);
            notify_user($pdo,(int)$t['requester_id'],$id,'Ticket approved',ticket_ref($id).' was approved by '.role_label($role).'.');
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
    require_role(['it']); $id=(int)($_POST['ticket_id']??0); $action=$_POST['status']??'in_progress'; $note=trim($_POST['note']??'');
    $allowed=['in_progress','closed','return_user','submit_admin'];
    if (in_array($action,$allowed,true)) {
        $s=$pdo->prepare("SELECT * FROM tickets WHERE id=? AND status IN ('pending_it','in_progress')"); $s->execute([$id]); $t=$s->fetch();
        if ($t) {
            $status=$action==='submit_admin'?'pending_admin':($action==='return_user'?'closed':$action);
            $historyAction=$action==='submit_admin'?'submitted_to_admin':($action==='return_user'?'submitted_to_user':$action);
            $pdo->prepare('UPDATE tickets SET status=?,closed_at='.($status==='closed'?'NOW()':'NULL').' WHERE id=?')->execute([$status,$id]);
            $pdo->prepare('INSERT INTO ticket_history (ticket_id,user_id,action,remarks,from_status,to_status) VALUES (?,?,?,?,?,?)')->execute([$id,$me['id'],$historyAction,$note,$t['status'],$status]);
            if ($action==='submit_admin') {
                notify_role($pdo,'admin',null,$id,'Ticket returned by IT for Admin review',ticket_ref($id).' was submitted by IT for Admin review.');
            } else {
                $message=$action==='return_user'?'IT has returned the completed ticket to you.':'Ticket update: '.status_label($status);
                notify_user($pdo,(int)$t['requester_id'],$id,'Ticket update',$message);
            }
        }
    }
    redirect('index.php?page=ticket&id='.$id);
}
if ($page==='read_notification') { $id=(int)($_GET['id']??0); $pdo->prepare('UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?')->execute([$id,$me['id']]); redirect('index.php?page=notifications'); }

if ($page==='departments') {
    require_role(['superuser']);
    $notice='';
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        $action=$_POST['action']??'';
        try {
            if ($action==='add') {
                $name=trim($_POST['name']??'');
                if ($name==='') $notice='Enter a department name.';
                elseif (strlen($name)>120) $notice='Department names must be 120 characters or fewer.';
                else { $s=$pdo->prepare('INSERT INTO departments (name) VALUES (?)'); $s->execute([$name]); redirect('index.php?page=departments&saved=added'); }
            } elseif ($action==='rename') {
                $id=(int)($_POST['department_id']??0); $name=trim($_POST['name']??'');
                if ($id<1 || $name==='') $notice='Enter a valid department name.';
                elseif (strlen($name)>120) $notice='Department names must be 120 characters or fewer.';
                else { $s=$pdo->prepare('UPDATE departments SET name=? WHERE id=?'); $s->execute([$name,$id]); redirect('index.php?page=departments&saved=updated'); }
            } elseif ($action==='assign_head') {
                $dept=(int)($_POST['department_id']??0); $userId=(int)($_POST['user_id']??0);
                $check=$pdo->prepare('SELECT id FROM departments WHERE id=?'); $check->execute([$dept]);
                $person=$pdo->prepare("SELECT id FROM users WHERE id=? AND is_active=1 AND role IN ('end_user','department_head')"); $person->execute([$userId]);
                if (!$check->fetchColumn() || !$person->fetchColumn()) $notice='Choose an existing department and an active End User or Department Approver.';
                else {
                    $s=$pdo->prepare("UPDATE users SET role='department_head' WHERE id=?");
                    $s->execute([$userId]);
                    $link=$pdo->prepare('INSERT IGNORE INTO user_department_approvers (user_id,department_id) VALUES (?,?)');
                    $link->execute([$userId,$dept]);
                    redirect('index.php?page=departments&saved=head');
                }
            } elseif ($action==='delete') {
                $id=(int)($_POST['department_id']??0);
                $check=$pdo->prepare('SELECT id FROM departments WHERE id=?'); $check->execute([$id]);
                if (!$check->fetchColumn()) $notice='Department not found.';
                else {
                    $users=$pdo->prepare('SELECT COUNT(*) FROM users WHERE department_id=?'); $users->execute([$id]);
                    $tickets=$pdo->prepare('SELECT COUNT(*) FROM tickets WHERE department_id=?'); $tickets->execute([$id]);
                    $userCount=(int)$users->fetchColumn(); $ticketCount=(int)$tickets->fetchColumn();
                    if ($userCount>0 || $ticketCount>0) $notice='This department cannot be deleted while it has '.$userCount.' assigned user(s) and '.$ticketCount.' ticket(s). Reassign them first.';
                    else { $s=$pdo->prepare('DELETE FROM departments WHERE id=?'); $s->execute([$id]); redirect('index.php?page=departments&saved=deleted'); }
                }
            }
        } catch (PDOException $e) {
            $notice='That department name may already exist, or the change could not be saved. Please check and try again.';
        }
    }
    $saved=$_GET['saved']??'';
    $messages=['added'=>'Department added successfully.','updated'=>'Department name updated.','head'=>'Department Approver assigned successfully.','deleted'=>'Department deleted.'];
    if (isset($messages[$saved])) $notice=$messages[$saved];
    $departments=$pdo->query("SELECT d.id,d.name,
        (SELECT COUNT(*) FROM users u WHERE u.department_id=d.id) AS user_count,
        (SELECT COUNT(*) FROM tickets t WHERE t.department_id=d.id) AS ticket_count
        FROM departments d ORDER BY d.name")->fetchAll();
    $heads=$pdo->query("SELECT u.id,u.full_name,uda.department_id,d.name AS department
        FROM user_department_approvers uda JOIN users u ON u.id=uda.user_id JOIN departments d ON d.id=uda.department_id
        WHERE u.role='department_head' AND u.is_active=1 ORDER BY d.name,u.full_name")->fetchAll();
    $eligible=$pdo->query("SELECT u.id,u.full_name,u.role,d.name AS department
        FROM users u LEFT JOIN departments d ON d.id=u.department_id
        WHERE u.is_active=1 AND u.role IN ('end_user','department_head') ORDER BY u.full_name")->fetchAll();
    layout_header('Department management');
    echo '<div class="hero"><div><p class="eyebrow">SUPERUSER SETTINGS</p><h1>Department Management</h1><p>Add departments, update names and assign Department Approvers.</p></div></div>';
    if ($notice!=='') echo '<p class="notice">'.e($notice).'</p>';
    echo '<section class="panel department-add"><h2>Add department</h2><form method="post" class="inline-form"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="add"><label>Department name<input name="name" maxlength="120" placeholder="Enter department name" required></label><button>Add department</button></form></section>';
    echo '<h2>Existing departments</h2><div class="department-grid">';
    foreach ($departments as $d) {
        $deptHeads=array_values(array_filter($heads,static fn($h)=>(int)$h['department_id']===(int)$d['id']));
        echo '<section class="panel department-card"><form method="post" class="form"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="rename"><input type="hidden" name="department_id" value="'.(int)$d['id'].'"><label>Department name<input name="name" maxlength="120" value="'.e($d['name']).'" required></label><button class="small">Save name</button></form>';
        echo '<div class="department-metrics"><span><strong>'.(int)$d['user_count'].'</strong> Users</span><span><strong>'.(int)$d['ticket_count'].'</strong> Tickets</span></div>';
        echo '<div class="assigned-heads"><b>Department Approver'.(count($deptHeads)===1?'':'s').':</b> ';
        if ($deptHeads) echo e(implode(', ',array_column($deptHeads,'full_name'))); else echo '<span class="muted">Not assigned</span>';
        echo '</div>';
        echo '<form method="post" class="form assign-form"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="assign_head"><input type="hidden" name="department_id" value="'.(int)$d['id'].'"><label>Assign Department Approver<select name="user_id" required><option value="">Choose an active user</option>';
        foreach ($eligible as $person) echo '<option value="'.(int)$person['id'].'">'.e($person['full_name'].' — '.($person['department']?:'No department').' ('.role_label($person['role']).')').'</option>';
        echo '</select></label><button class="small">Assign Department Approver</button></form>';
        $canDelete=((int)$d['user_count']===0 && (int)$d['ticket_count']===0);
        echo '<form method="post" class="delete-department" onsubmit="return confirm(\'Delete this department?\')"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="delete"><input type="hidden" name="department_id" value="'.(int)$d['id'].'"><button class="small danger" '.($canDelete?'':'disabled title="Reassign all users and tickets first"').'>Delete department</button>'.($canDelete?'':'<span class="muted">Reassign users and tickets before deletion.</span>').'</form>';
        echo '</section>';
    }
    if (!$departments) echo '<div class="panel">No departments have been created yet.</div>';
    echo '</div>';
    layout_footer(); exit;
}

if ($page==='users') {
    require_role(['superuser']);
    $notice='';
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        $action=$_POST['action']??'save';
        $id=(int)($_POST['id']??0);
        if ($action==='create') {
            $name=trim($_POST['full_name']??''); $username=trim($_POST['username']??''); $password=$_POST['password']??''; $newRole=$_POST['role']??'end_user'; $dept=(int)($_POST['department_id']??0);
            $allowed=['end_user','department_head','admin','final_approval','it','superuser'];
            if ($name==='' || $username==='' || strlen($password)<10 || !in_array($newRole,$allowed,true)) $notice='Enter a name, username, valid role and password of at least 10 characters.';
            else { try { $q=$pdo->prepare('INSERT INTO users (full_name,username,password_hash,role,department_id,is_active) VALUES (?,?,?,?,?,1)'); $q->execute([$name,$username,password_hash($password,PASSWORD_DEFAULT),$newRole,$dept?:null]); redirect('index.php?page=users&saved=created'); } catch (PDOException $e) { $notice='Username may already be in use, or the account could not be created.'; } }
        } elseif ($id===(int)$me['id']) {
            $notice='You cannot edit or delete your own account from this page.';
        } elseif ($action==='delete') {
            $check=$pdo->prepare('SELECT id FROM users WHERE id=?'); $check->execute([$id]);
            if (!$check->fetchColumn()) $notice='User not found.';
            else {
                $tickets=$pdo->prepare('SELECT COUNT(*) FROM tickets WHERE requester_id=?'); $tickets->execute([$id]);
                $history=$pdo->prepare('SELECT COUNT(*) FROM ticket_history WHERE user_id=?'); $history->execute([$id]);
                if ((int)$tickets->fetchColumn()>0 || (int)$history->fetchColumn()>0) {
                    $notice='This account cannot be deleted because it is linked to ticket records or ticket history. Deactivate it instead to preserve records.';
                } else {
                    try {
                        $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
                        redirect('index.php?page=users&saved=deleted');
                    } catch (PDOException $e) {
                        $notice='This account is still referenced by another record and cannot be deleted. Deactivate it instead to preserve existing data.';
                    }
                }
            }
        } else {
            $name=trim($_POST['full_name']??''); $username=trim($_POST['username']??'');
            $newRole=$_POST['role']??'end_user'; $dept=(int)($_POST['department_id']??0); $active=isset($_POST['active'])?1:0;
            $allowed=['end_user','department_head','admin','final_approval','it','superuser'];
            if ($name==='' || $username==='') $notice='Full name and username are required.';
            elseif (!in_array($newRole,$allowed,true)) $notice='Invalid account role.';
            else {
                try {
                    $q=$pdo->prepare('UPDATE users SET full_name=?,username=?,role=?,department_id=?,is_active=? WHERE id=?');
                    $q->execute([$name,$username,$newRole,$dept?:null,$active,$id]);
                    redirect('index.php?page=users&saved=updated');
                } catch (PDOException $e) { $notice='Username may already be in use, or the account could not be updated.'; }
            }
        }
    }
    if (($_GET['saved']??'')==='updated') $notice='User account updated.';
    if (($_GET['saved']??'')==='created') $notice='User account created.';
    if (($_GET['saved']??'')==='deleted') $notice='User account deleted.';
    $departments=get_departments($pdo);
    $search=trim($_GET['q']??'');
    if ($search!=='') { $q=$pdo->prepare('SELECT * FROM users WHERE full_name LIKE ? OR username LIKE ? ORDER BY full_name'); $like='%'.$search.'%'; $q->execute([$like,$like]); $users=$q->fetchAll(); }
    else $users=$pdo->query('SELECT * FROM users ORDER BY full_name')->fetchAll();
    layout_header('User management');
    echo '<div class="hero"><div><p class="eyebrow">ACCOUNT SETTINGS</p><h1>User Management</h1><p>Edit user details, roles, departments and account status.</p></div></div>';
    if ($notice!=='') echo '<p class="notice">'.e($notice).'</p>';
    echo '<section class="panel user-create"><h2>Create user account</h2><form method="post" class="inline-form"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="action" value="create"><label>Full name<input name="full_name" required></label><label>Username<input name="username" required></label><label>Temporary password<input type="password" name="password" minlength="10" required></label><label>Role<select name="role">';
    foreach (['end_user','department_head','admin','final_approval','it','superuser'] as $r) echo '<option value="'.$r.'">'.e(role_label($r)).'</option>';
    echo '</select></label><label>Department<select name="department_id"><option value="">No department</option>'; foreach ($departments as $d) echo '<option value="'.(int)$d['id'].'">'.e($d['name']).'</option>'; echo '</select></label><button type="submit">Create user</button></form></section>';
    echo '<form method="get" class="filters"><input type="hidden" name="page" value="users"><label>Search users<input name="q" value="'.e($search).'" placeholder="Name or username"></label><button type="submit">Search</button><a class="button" href="index.php?page=users">Clear</a></form>';
    echo '<div class="panel user-management"><div class="table-wrap"><table><tr><th>Name</th><th>Username</th><th>Role</th><th>Department</th><th>Active</th><th>Actions</th></tr>';
    foreach ($users as $u) {
        $formId='save-user-'.(int)$u['id'];
        echo '<tr><td><form id="'.$formId.'" method="post"></form><input form="'.$formId.'" type="hidden" name="csrf" value="'.e(csrf_token()).'"><input form="'.$formId.'" type="hidden" name="id" value="'.(int)$u['id'].'"><input form="'.$formId.'" name="full_name" value="'.e($u['full_name']).'" required></td><td><input form="'.$formId.'" name="username" value="'.e($u['username']).'" required></td><td><select form="'.$formId.'" name="role">';
        foreach (['end_user','department_head','admin','final_approval','it','superuser'] as $r) echo '<option value="'.$r.'" '.($u['role']===$r?'selected':'').'>'.e(role_label($r)).'</option>';
        echo '</select></td><td><select form="'.$formId.'" name="department_id"><option value="">No department</option>';
        foreach ($departments as $d) echo '<option value="'.(int)$d['id'].'" '.((int)$u['department_id']===(int)$d['id']?'selected':'').'>'.e($d['name']).'</option>';
        echo '</select></td><td><label class="active-toggle"><input form="'.$formId.'" type="checkbox" name="active" '.($u['is_active']?'checked':'').'> Active</label></td><td class="user-actions"><button form="'.$formId.'" class="small" type="submit">Save</button>';
        if ((int)$u['id']!==(int)$me['id']) echo '<form method="post" onsubmit="return confirm(\'Delete this user account? This cannot be undone.\')"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="id" value="'.(int)$u['id'].'"><input type="hidden" name="action" value="delete"><button class="small danger" type="submit">Delete</button></form>';
        else echo '<span class="muted">Current account</span>';
        echo '</td></tr>';
    }
    echo '</table></div></div>';
    layout_footer(); exit;
}

if ($page==='new_ticket') {
    layout_header('New ticket'); echo '<h1>Create a ticket</h1><form class="panel form" method="post" action="index.php?page=create_ticket"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><label>Subject<input name="title" required maxlength="180"></label><label>Description<textarea name="description" required rows="6"></textarea></label><label>Priority<select name="priority"><option>low</option><option selected>normal</option><option>high</option><option>urgent</option></select></label><button>Submit ticket</button></form>'; layout_footer(); exit;
}
if ($page==='ticket') {
    $id=(int)($_GET['id']??0); $s=$pdo->prepare('SELECT t.*,u.full_name requester,d.name department FROM tickets t JOIN users u ON u.id=t.requester_id LEFT JOIN departments d ON d.id=t.department_id WHERE t.id=?'); $s->execute([$id]); $t=$s->fetch();
    if (!$t) { http_response_code(404); exit('Not found'); }
    $canSee=$role==='superuser'||$role==='admin'||$role==='final_approval'||$role==='it'||(int)$t['requester_id']===(int)$me['id']||($role==='department_head'&&is_department_approver($pdo,(int)$me['id'],(int)$t['department_id']));
    if (!$canSee) { http_response_code(403); exit('Forbidden'); }
    layout_header(ticket_ref($id)); echo '<h1>'.e(ticket_ref($id)).' · '.e($t['title']).'</h1><div class="panel"><p><b>Requester:</b> '.e($t['requester']).' &nbsp; <b>Department:</b> '.e($t['department']).'</p><p><b>Status:</b> '.e(status_label($t['status'])).' &nbsp; <b>Priority:</b> '.e($t['priority']).'</p><p>'.nl2br(e($t['description'])).'</p>';
    if (($role==='department_head' && $t['status']==='pending_department' && is_department_approver($pdo,(int)$me['id'],(int)$t['department_id'])) || ($role==='admin'&&$t['status']==='pending_admin') || ($role==='final_approval'&&$t['status']==='pending_final')) {
        echo '<form method="post" action="index.php?page=decision" class="form"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="ticket_id" value="'.$id.'"><label>Remarks (required for rejection)<textarea name="remark"></textarea></label><button name="action" value="approve">Approve</button><button class="danger" name="action" value="reject">Reject</button></form>';
    }
    if ($role==='it' && in_array($t['status'],['pending_it','in_progress'],true)) echo '<form method="post" action="index.php?page=it_update" class="form"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="ticket_id" value="'.$id.'"><label>IT action<select name="status"><option value="in_progress">In progress</option><option value="return_user">Submit completed ticket to User</option><option value="submit_admin">Submit ticket to Admin for review</option></select></label><label>Work notes / handoff remarks<textarea name="note"></textarea></label><button>Submit update</button></form>';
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
    if ($role==='department_head') { $sql.=' AND EXISTS (SELECT 1 FROM user_department_approvers uda WHERE uda.user_id=? AND uda.department_id=t.department_id)'; $args[]=$me['id']; }
    $sql.=' ORDER BY t.created_at DESC'; $s=$pdo->prepare($sql); $s->execute($args);
    layout_header('History and reports'); echo '<h1>Ticket history / reports</h1><form class="filters" method="get"><input type="hidden" name="page" value="reports"><label>From<input type="date" name="from" value="'.e($from).'"></label><label>To<input type="date" name="to" value="'.e($to).'"></label><label>Department<select name="department_id"><option value="0">All</option>'; foreach(get_departments($pdo) as $d) echo '<option value="'.$d['id'].'" '.($dept===$d['id']?'selected':'').'>'.e($d['name']).'</option>'; echo '</select></label><button>Filter</button><button type="button" onclick="window.print()">Print</button></form><div class="panel"><table><tr><th>Reference</th><th>Subject</th><th>Requester</th><th>Department</th><th>Status</th><th>Date</th></tr>';
    foreach($s as $t) echo '<tr><td><a href="index.php?page=ticket&id='.$t['id'].'">'.e(ticket_ref((int)$t['id'])).'</a></td><td>'.e($t['title']).'</td><td>'.e($t['requester']).'</td><td>'.e($t['department']).'</td><td>'.e(status_label($t['status'])).'</td><td>'.e($t['created_at']).'</td></tr>';
    echo '</table></div>'; layout_footer(); exit;
}

layout_header('Dashboard');
echo '<div class="hero"><div><p class="eyebrow">WORKFLOW OVERVIEW</p><h1>Hello, '.e($me['full_name']).'</h1><p>Track requests, approvals and IT work in one place.</p></div><a class="button" href="index.php?page=new_ticket">＋ New ticket</a></div>';
$counts=$pdo->prepare('SELECT status,COUNT(*) total FROM tickets WHERE 1=1'.($role==='end_user'?' AND requester_id=?':($role==='department_head'?' AND EXISTS (SELECT 1 FROM user_department_approvers uda WHERE uda.user_id=? AND uda.department_id=tickets.department_id)':'')).' GROUP BY status');
$args=$role==='end_user'?[$me['id']]:($role==='department_head'?[$me['id']]:[]); $counts->execute($args);
echo '<div class="stats">'; foreach($counts as $c) echo '<div class="stat"><span>'.e(status_label($c['status'])).'</span><strong>'.(int)$c['total'].'</strong></div>'; echo '</div>';
$where='1=1'; $args=[];
if ($role==='end_user') { $where.=' AND t.requester_id=?'; $args[]=$me['id']; }
elseif ($role==='department_head') { $where.=' AND EXISTS (SELECT 1 FROM user_department_approvers uda WHERE uda.user_id=? AND uda.department_id=t.department_id)'; $args[]=$me['id']; }
elseif ($role==='admin') $where.=" AND t.status IN ('pending_admin','pending_parts_admin','pending_parts_fulfilment')";
elseif ($role==='final_approval') $where.=" AND t.status IN ('pending_final','pending_parts_final')";
elseif ($role==='it') $where.=" AND t.status IN ('pending_it','in_progress')";
elseif ($role==='department_head') $where.=" AND t.status='pending_department'";
$sql='SELECT t.*,u.full_name requester,d.name department FROM tickets t JOIN users u ON u.id=t.requester_id LEFT JOIN departments d ON d.id=t.department_id WHERE '.$where.' ORDER BY t.created_at DESC LIMIT 100';
$s=$pdo->prepare($sql); $s->execute($args);
echo '<h2>'.(in_array($role,['admin','final_approval','it'])?'Your work queue':'Department / personal tickets').'</h2><div class="panel"><table><tr><th>Reference</th><th>Subject</th><th>Requester</th><th>Department</th><th>Status</th><th>Created</th></tr>';
foreach($s as $t) echo '<tr><td><a href="index.php?page=ticket&id='.$t['id'].'">'.e(ticket_ref((int)$t['id'])).'</a></td><td>'.e($t['title']).'</td><td>'.e($t['requester']).'</td><td>'.e($t['department']).'</td><td><span class="pill">'.e(status_label($t['status'])).'</span></td><td>'.e($t['created_at']).'</td></tr>';
echo '</table></div>'; layout_footer();