<?php $active = html_escape($this->input->get('type'));?>
<?php if (is_parent_loggedin()): ?>
<?php $this->load->view('communication/'. $inside_subview . '.php'); ?>
<?php else: ?>
<?php
$mb_user = loggedin_role_id() . '-' . get_loggedin_user_id();
$mb_inbox_total = $this->db->where(array('reciever' => $mb_user, 'trash_inbox' => 0))->count_all_results('message');
$mb_inbox_unread = $this->db->where(array('reciever' => $mb_user, 'trash_inbox' => 0, 'read_status' => 0))->count_all_results('message');
$mb_sent_total = $this->db->where(array('sender' => $mb_user, 'trash_sent' => 0))->count_all_results('message');
?>
<div class="row">
	<div class="col-md-3">
		<div class="panel mailbox">
			<div class="panel-heading">
				<h3 class="panel-title">Mailbox Folder</h3>
			</div>
			<div class="panel-body">
				<a href="<?=base_url('communication/mailbox/compose')?>" class="btn btn-default btn-block mb-md"><i class="fas fa-envelope"></i> <?=translate('compose')?></a>
				<?php if (!is_parent_loggedin() && loggedin_role_id() != 7): ?>
				<a href="<?=base_url('communication/mailbox/bulk')?>" class="btn btn-default btn-block mb-md"><i class="fas fa-bullhorn"></i> Bulk Message to Parents</a>
				<?php endif; ?>
				
				<ul class="nav nav-pills nav-stacked">
					<li class="<?php if ($inside_subview == 'message_inbox' || $active == 'inbox') echo 'active'; ?>">
						<a href="<?=base_url('communication/mailbox/inbox')?>">
							<i class="far fa-envelope"></i>
							<?=translate('inbox')?> <span class="label text-weight-normal pull-right" title="Total inbox messages"><?=$mb_inbox_total?></span><?php if ($mb_inbox_unread > 0): ?><span class="label label-danger text-weight-normal pull-right mr-xs" title="Unread"><?=$mb_inbox_unread?> new</span><?php endif; ?>
						</a>
					</li>
					<li class="<?php if ($inside_subview == 'message_sent' || $active == 'sent') echo 'active'; ?>">
						<a href="<?=base_url('communication/mailbox/sent')?>"> <i class="fas fa-share-square"></i>
							<?=translate('sent')?> <span class="label text-weight-normal pull-right" title="Total sent messages"><?=$mb_sent_total?></span>
						</a>
					</li>
					<li class="<?php if ($inside_subview == 'message_important') echo 'active'; ?>">
						<a href="<?=base_url('communication/mailbox/important')?>"> <i class="far fa-bell text-yellow"></i>
							<?=translate('important')?>
						</a>
					</li>
					<li class="<?php if ($inside_subview == 'message_trash') echo 'active'; ?>">
						<a href="<?=base_url('communication/mailbox/trash')?>"> 
							<i class="far fa-trash-alt"></i> <?=translate('trash')?>
						</a>
					</li>
				</ul>
			</div>
		</div>
	</div>
	<div class="col-md-9">
		<?php $this->load->view('communication/'. $inside_subview . '.php') ?>
	</div>
</div>
<?php endif; ?>
