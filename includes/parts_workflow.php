<?php
/**
 * Parts / replacement approval workflow.
 * Included by index.php after authentication and CSRF verification.
 */
function parts_history(PDO $pdo, int $ticketId, int $userId, string $action, string $remarks, string $from, string $to): void {
    $s=$pdo->prepare('INSERT INTO ticket_history (ticket_id,user_id,action,remarks,from_status,to_status) VALUES (?,?,?,?,?,?)');
    $s->execute([$ticketId,$userId,$action,$remarks,$from,$to]);
}

if ($page==='parts_request' && $_SERVER['REQUEST_METHOD']==='POST') {
    require_role(['it']);
    $ticketId=(int)($_POST['ticket_id']??0);
    $item=trim($_POST['item_name']??'');
    $spec=trim($_POST['specification']??'');
    $reason=trim($_POST['reason']??'');
    $recommendation=trim($_POST['it_recommendation']??'');
    $qty=(int)($_POST['quantity']??1);
    $unitRaw=trim($_POST['estimated_unit_cost']??'');
    $unit=($unitRaw!=='' && is_numeric($unitRaw) && (float)$unitRaw>=0)?(float)$unitRaw:null;
    $total=$unit===null?null:$unit*$qty;
    $s=$pdo->prepare("SELECT * FROM tickets WHERE id=? AND status IN ('pending_it','in_progress')");
    $s->execute([$ticketId]); $t=$s->fetch();
    if (!$t || $item==='' || $reason==='' || $qty<1) redirect('index.php?page=ticket&id='.$ticketId.'&parts_error=1');
    $pdo->beginTransaction();
    try {
        $s=$pdo->prepare("INSERT INTO parts_requests (ticket_id,requested_by,item_name,specification,quantity,reason,estimated_unit_cost,estimated_total_cost,it_recommendation,status) VALUES (?,?,?,?,?,?,?,?,?,'pending_admin')");
        $s->execute([$ticketId,$me['id'],$item,$spec,$qty,$reason,$unit,$total,$recommendation]);
        $requestId=(int)$pdo->lastInsertId();
        $pdo->prepare("UPDATE tickets SET status='pending_parts_admin',closed_at=NULL WHERE id=?")->execute([$ticketId]);
        parts_history($pdo,$ticketId,(int)$me['id'],'parts_request_submitted',"Parts request #{$requestId}: {$item} (Qty {$qty}). {$reason}",$t['status'],'pending_parts_admin');
        notify_role($pdo,'admin',null,$ticketId,'Parts / replacement approval required',ticket_ref($ticketId).' has a parts/replacement request awaiting Admin review.');
        $pdo->commit();
    } catch(Throwable $e) { $pdo->rollBack(); throw $e; }
    redirect('index.php?page=ticket&id='.$ticketId);
}

if ($page==='parts_decision' && $_SERVER['REQUEST_METHOD']==='POST') {
    require_role(['admin','final_approval']);
    $requestId=(int)($_POST['request_id']??0);
    $decision=$_POST['decision']??'';
    $remarks=trim($_POST['remarks']??'');
    $s=$pdo->prepare('SELECT pr.*,t.status ticket_status,t.requester_id FROM parts_requests pr JOIN tickets t ON t.id=pr.ticket_id WHERE pr.id=?');
    $s->execute([$requestId]); $pr=$s->fetch();
    if (!$pr) { http_response_code(404); exit('Parts request not found.'); }
    $isAdmin=$role==='admin' && $pr['status']==='pending_admin' && $pr['ticket_status']==='pending_parts_admin';
    $isFinal=$role==='final_approval' && $pr['status']==='pending_final' && $pr['ticket_status']==='pending_parts_final';
    if ((!$isAdmin && !$isFinal) || !in_array($decision,['approve','reject'],true) || ($decision==='reject' && $remarks==='')) {
        redirect('index.php?page=ticket&id='.$pr['ticket_id']);
    }
    $pdo->beginTransaction();
    try {
        if ($decision==='approve' && $isAdmin) {
            $pdo->prepare("UPDATE parts_requests SET status='pending_final',admin_remarks=? WHERE id=?")->execute([$remarks,$requestId]);
            $pdo->prepare("UPDATE tickets SET status='pending_parts_final' WHERE id=?")->execute([$pr['ticket_id']]);
            parts_history($pdo,(int)$pr['ticket_id'],(int)$me['id'],'parts_admin_approved',$remarks,'pending_parts_admin','pending_parts_final');
            notify_role($pdo,'final_approval',null,(int)$pr['ticket_id'],'Parts request awaiting final approval',ticket_ref((int)$pr['ticket_id']).' has an Admin-approved parts/replacement request.');
        } elseif ($decision==='approve' && $isFinal) {
            $pdo->prepare("UPDATE parts_requests SET status='approved_waiting_fulfilment',final_remarks=? WHERE id=?")->execute([$remarks,$requestId]);
            $pdo->prepare("UPDATE tickets SET status='pending_parts_fulfilment' WHERE id=?")->execute([$pr['ticket_id']]);
            parts_history($pdo,(int)$pr['ticket_id'],(int)$me['id'],'parts_final_approved',$remarks,'pending_parts_final','pending_parts_fulfilment');
            notify_role($pdo,'admin',null,(int)$pr['ticket_id'],'Parts request approved – fulfilment required',ticket_ref((int)$pr['ticket_id']).' is approved. Record the purchase/stock issue and receipt when fulfilled.');
            notify_user($pdo,(int)$pr['requester_id'],(int)$pr['ticket_id'],'Parts request approved',ticket_ref((int)$pr['ticket_id']).' parts/replacement request received final approval.');
        } else {
            $from=$pr['ticket_status'];
            $pdo->prepare("UPDATE parts_requests SET status='returned_to_it',".($isAdmin?'admin_remarks':'final_remarks')."=? WHERE id=?")->execute([$remarks,$requestId]);
            $pdo->prepare("UPDATE tickets SET status='pending_it' WHERE id=?")->execute([$pr['ticket_id']]);
            parts_history($pdo,(int)$pr['ticket_id'],(int)$me['id'],'parts_request_rejected',$remarks,$from,'pending_it');
            notify_role($pdo,'it',null,(int)$pr['ticket_id'],'Parts request returned to IT',ticket_ref((int)$pr['ticket_id']).' was returned with remarks: '.$remarks);
            notify_user($pdo,(int)$pr['requested_by'],(int)$pr['ticket_id'],'Parts request needs revision',ticket_ref((int)$pr['ticket_id']).' was returned: '.$remarks);
        }
        $pdo->commit();
    } catch(Throwable $e) { $pdo->rollBack(); throw $e; }
    redirect('index.php?page=ticket&id='.$pr['ticket_id']);
}

if ($page==='parts_fulfilment' && $_SERVER['REQUEST_METHOD']==='POST') {
    require_role(['admin']);
    $requestId=(int)($_POST['request_id']??0);
    $reference=trim($_POST['fulfilment_reference']??'');
    $notes=trim($_POST['fulfilment_notes']??'');
    $s=$pdo->prepare("SELECT pr.*,t.status ticket_status,t.requester_id FROM parts_requests pr JOIN tickets t ON t.id=pr.ticket_id WHERE pr.id=? AND pr.status='approved_waiting_fulfilment' AND t.status='pending_parts_fulfilment'");
    $s->execute([$requestId]); $pr=$s->fetch();
    if (!$pr) { http_response_code(404); exit('Approved parts request not found.'); }
    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE parts_requests SET status='returned_to_it',fulfilment_reference=?,fulfilment_notes=?,fulfilled_by=?,fulfilled_at=NOW() WHERE id=?")
            ->execute([$reference,$notes,$me['id'],$requestId]);
        $pdo->prepare("UPDATE tickets SET status='pending_it' WHERE id=?")->execute([$pr['ticket_id']]);
        parts_history($pdo,(int)$pr['ticket_id'],(int)$me['id'],'parts_fulfilled_and_returned_to_it',"Reference: {$reference}. {$notes}",'pending_parts_fulfilment','pending_it');
        notify_role($pdo,'it',null,(int)$pr['ticket_id'],'Parts available – ticket returned to IT',ticket_ref((int)$pr['ticket_id']).' parts/replacement fulfilment has been recorded. Resume work.');
        notify_user($pdo,(int)$pr['requester_id'],(int)$pr['ticket_id'],'Parts / replacement available',ticket_ref((int)$pr['ticket_id']).' is returning to IT for completion.');
        $pdo->commit();
    } catch(Throwable $e) { $pdo->rollBack(); throw $e; }
    redirect('index.php?page=ticket&id='.$pr['ticket_id']);
}

function render_parts_panel(PDO $pdo, array $ticket, array $me): void {
    $role=$me['role']; $id=(int)$ticket['id'];
    $s=$pdo->prepare('SELECT pr.*,u.full_name requester_name,fu.full_name fulfiller_name FROM parts_requests pr JOIN users u ON u.id=pr.requested_by LEFT JOIN users fu ON fu.id=pr.fulfilled_by WHERE pr.ticket_id=? ORDER BY pr.created_at DESC');
    $s->execute([$id]); $requests=$s->fetchAll();
    echo '<h2>Parts / Replacement Requests</h2>';
    if ($role==='it' && in_array($ticket['status'],['pending_it','in_progress'],true)) {
        echo '<details class="panel"><summary><b>Submit parts / replacement request</b></summary><form method="post" action="index.php?page=parts_request" class="form"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="ticket_id" value="'.$id.'"><label>Part / equipment name<input name="item_name" maxlength="180" required></label><label>Specification / model<textarea name="specification" rows="2"></textarea></label><label>Quantity<input type="number" name="quantity" min="1" value="1" required></label><label>Reason required<textarea name="reason" required rows="3"></textarea></label><label>Estimated unit cost<input type="number" name="estimated_unit_cost" min="0" step="0.01"></label><label>IT recommendation<textarea name="it_recommendation" rows="3"></textarea></label><button>Send to Admin for approval</button></form></details>';
    }
    if (!$requests) { echo '<p class="muted">No parts or replacement requests for this ticket.</p>'; return; }
    foreach ($requests as $r) {
        echo '<div class="panel"><p><b>'.e($r['item_name']).'</b> · Qty '.(int)$r['quantity'].' · '.e(status_label($r['status'])).'</p>';
        if ($r['specification']) echo '<p><b>Specification:</b> '.nl2br(e($r['specification'])).'</p>';
        echo '<p><b>Reason:</b> '.nl2br(e($r['reason'])).'</p>';
        if ($r['estimated_total_cost']!==null) echo '<p><b>Estimated total:</b> '.number_format((float)$r['estimated_total_cost'],2).'</p>';
        if ($r['it_recommendation']) echo '<p><b>IT recommendation:</b> '.nl2br(e($r['it_recommendation'])).'</p>';
        if ($r['admin_remarks']) echo '<p><b>Admin remarks:</b> '.nl2br(e($r['admin_remarks'])).'</p>';
        if ($r['final_remarks']) echo '<p><b>Final Approval remarks:</b> '.nl2br(e($r['final_remarks'])).'</p>';
        if ($r['fulfilment_reference'] || $r['fulfilment_notes']) echo '<p><b>Fulfilment:</b> '.e($r['fulfilment_reference']).' '.nl2br(e($r['fulfilment_notes'])).'</p>';
        $canAdmin=$role==='admin' && $r['status']==='pending_admin';
        $canFinal=$role==='final_approval' && $r['status']==='pending_final';
        if ($canAdmin || $canFinal) {
            echo '<form method="post" action="index.php?page=parts_decision" class="form"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="request_id" value="'.$r['id'].'"><label>Remarks (required for rejection)<textarea name="remarks"></textarea></label><button name="decision" value="approve">'.($canAdmin?'Approve and send to Final Approval':'Approve and authorize').'</button><button class="danger" name="decision" value="reject">Reject / return to IT</button></form>';
        }
        if ($role==='admin' && $r['status']==='approved_waiting_fulfilment') {
            echo '<form method="post" action="index.php?page=parts_fulfilment" class="form"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="request_id" value="'.$r['id'].'"><label>Purchase / stock issue reference<input name="fulfilment_reference"></label><label>Fulfilment / received notes<textarea name="fulfilment_notes" required></textarea></label><button>Mark fulfilled and return ticket to IT</button></form>';
        }
        echo '</div>';
    }
}
