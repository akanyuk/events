<?php
/**
 * @var object $Module
 * @var array $user
 * @var array $group_roles
 * @var array $user_roles
 */
reset($user);
$lang_permissions = NFW::i()->getLang('permissions');
$managedEvents = $Module->getManagedEvents($user['id']);
?>
<script type="text/javascript">
$(document).ready(function(){
	
	// Update roles
	$('form[id="update-roles"]').activeForm({
		'success': function(response){
			$.jGrowl('<?php echo $lang_permissions['Success']?>');
		}
	});

	// Remove user from event managers
	$(document).on('click', 'button[data-action="remove-manager"]', function(e){
		e.preventDefault();

		var button = $(this);
		var row = button.closest('tr');
		if (!confirm('Remove this user from event managers?')) {
			return false;
		}

		button.prop('disabled', true);
		$.post('<?php echo $Module->formatURL('remove_manager')?>', {
			'user_id': <?php echo intval($user['id'])?>,
			'event_id': button.data('event-id')
		}).done(function(){
			row.remove();

			var tbody = $('table[id="managed-events-table"] tbody');
			if (!tbody.find('tr').length) {
				$('table[id="managed-events-table"]').hide();
				$('p[id="managed-events-empty"]').show();
			}
		}).fail(function(xhr){
			button.prop('disabled', false);

			var message = 'Unable to remove event manager';
			try {
				var response = $.parseJSON(xhr.responseText);
				if (response && response.errors && response.errors.general) {
					message = response.errors.general;
				}
			} catch (err) {}

			alert(message);
		});

		return false;
	});
});
</script>
<br />
<form id="update-roles" action="<?php echo $Module->formatURL('update').'&user_id='.$user['id']?>">
	<input type="hidden" name="form_sent" value="1" />

		<table class="table table-striped table-hover">	
			<thead>
				<tr>
					<th>Group</th>
					<th>User</th>
					<th style="width: 100%;"><?php echo $lang_permissions['Role rules']?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ($Module->roles as $role_name=>$role) { ?>
				<tr>
					<td>
						<label class="checkbox-inline">
							<input type="checkbox" disabled="disabled" title="Role from user's group" <?php if (in_array($role_name, $group_roles)) echo 'checked="checked"' ?> />
							&nbsp;
						</label>
					</td>
					<td style="white-space: nowrap;">
						<label class="checkbox-inline">
							<input type="checkbox" name="roles[<?php echo $role_name?>]" <?php if (in_array($role_name, $user_roles)) echo 'checked="checked"' ?> />
							<?php echo $role_name?>
						</label>
					</td>
					<td>
						<?php foreach ($role as $r) { ?>
		            		<div><small><?php echo htmlspecialchars($r['description'])?></small></div>
		            	<?php } ?>
					</td>
				</tr>
			<?php } ?>
			</tbody>
			<tfoot>
				<tr>
					<td colspan="2"></td>
					<td>
						<button type="submit" class="btn btn-primary"><span class="fa fa-save"></span> <?php echo $lang_permissions['Save changes']?></button>		
					</td>
				</tr>
			</tfoot>
		</table>
</form>

<hr />
<h4>Managed events</h4>
<?php if (empty($managedEvents)): ?>
<p class="text-muted">No managed events</p>
<?php else: ?>
<table id="managed-events-table" class="table table-striped table-hover">
	<thead>
		<tr>
			<th>Event</th>
			<th class="nowrap-column">Dates</th>
			<th></th>
		</tr>
	</thead>
	<tbody>
	<?php foreach ($managedEvents as $event) {
		$from = date('d.m.Y', intval($event['date_from']));
		$to = date('d.m.Y', intval($event['date_to']));
		$dates = $from == $to ? $from : $from . ' - ' . $to;
		$linkAttr = $event['is_hidden'] ? ' class="text-muted" title="Hidden event"' : '';
	?>
		<tr>
			<td><a<?php echo $linkAttr ?> href="<?php echo NFW::i()->base_path . 'admin/events?action=update&record_id=' . intval($event['id'])?>"><?php echo htmlspecialchars($event['title'])?></a></td>
			<td class="nowrap-column"><?php echo htmlspecialchars($dates)?></td>
			<td class="nowrap-column"><button type="button" class="btn btn-danger btn-xs" data-action="remove-manager" data-event-id="<?php echo intval($event['id'])?>"><span class="glyphicon glyphicon-remove"></span> Remove</button></td>
		</tr>
	<?php } ?>
	</tbody>
</table>
<p id="managed-events-empty" class="text-muted" style="display: none;">No managed events</p>
<?php endif; ?>
