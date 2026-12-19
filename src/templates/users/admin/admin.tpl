<?php
/**
 * @var object $Module
 * @var array $records
 */
NFW::i()->assign('page_title', $Module->lang['Title_Users'].' / '.$Module->lang['Title_List']);

NFW::i()->registerResource('dataTables');
NFW::i()->registerResource('dataTables/Scroller');
NFW::i()->registerResource('jquery.activeForm');
?>
<script type="text/javascript">
$(document).ready(function(){
	// Action 'admin'
	var config =  dataTablesDefaultConfig;
	
	// Infinity scrolling
	config.scrollY = $(window).height() - $('table[id="users"]').offset().top - 130;
	config.deferRender = true;
	config.scroller = true;
	
	// Create columns
	config.columns = [
	    { },											// Username
	    { },											// Roles
	    { },											// Realname
	    { },											// City / Country
	    { 'className': 'nowrap' },						// E-Mail
	    { 'className': 'nowrap' },						// Registered
	    { 'orderable': false, 'className': 'nowrap' },	// Registered IP
	    { 'visible': false, 'searchable': false, 'orderable': false },	// Admin
	    { 'visible': false, 'searchable': false, 'orderable': false }	// Unverified
    ];

	config.order = [[5,'desc']];
	config.search = { 'search': <?php echo json_encode(isset($_GET['filter']) ? (string)$_GET['filter'] : '', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?> };

	var oTable = $('table[id="users"]').dataTable(config);

	// Managed events badge tooltip (delegated because Scroller re-renders rows)
	$('table[id="users"]').tooltip({
		'selector': '[data-managed-events-tooltip]',
		'container': 'body',
		'html': true
	});

	// Custom filtering function
	$('div[id="users_length"]').empty().html($('div[id="custom-filters"]').html());
	$('div[id="custom-filters"]').remove();

	// Custom filtering
	$.fn.dataTableExt.afnFiltering.push(
		function(settings, data, index) {
			var filter = $('select[id="user_filter"] option:selected').val();
			if (filter == 'all') {
				return true;
			}

			var rowData = settings.aoData[index] ? settings.aoData[index]._aData : null;
			if (!rowData) {
				return true;
			}
			if (filter == 'unverified') {
				return $.trim(rowData[8]) == '1';
			}
			if (filter == 'admins') {
				return $.trim(rowData[7]) == '1';
			}

			return true;
		}
	);

	$('select[id="user_filter"]').change(function(){
		oTable.fnDraw();
	});


	// Action 'insert
	var insertDialog = $('div[id="users-insert-dialog"]');
	insertDialog.modal({ 'show': false });

	$(document).on('click', 'button[id="users-insert"]', function(e, message){
		$('form[id="users-insert"]').resetForm().trigger('cleanErrors');
		$('form[id="users-insert"]').find('input[name="password"]').val(randomString(8));
		insertDialog.modal('show');
	});

	$('form[id="users-insert"]').activeForm({
		'success': function(response) {
			insertDialog.modal('hide');
			window.location.href = '<?php echo $Module->formatURL('update')?>&record_id=' + response.record_id;
			return false;
		}
	});
	
	$('button[id="users-insert-submit"]').click(function(){
		$('form[id="users-insert"]').submit();
	});

	$(document).on('click', 'a[role="ip2geo"]', function(){
		if ($(this).data('ip2geo-loaded') == 'success') {
		    $(this).popover('toggle');
		    return;
		}

		var selector = $(this);

		$.get('<?php echo $Module->formatURL('ip2geo')?>&ip=' + $(this).data('ip'), function(response){
			var content = response.result == 'success' ? '<div>' + response.city + '</div><div>' + response.region + '</div><div>' + response.country + '</div>' : 'Unknown geo location';

			selector.popover({
				'container': 'body',
				'placement': 'left',
				'trigger': 'focus',
				'html': true,
				'content': content
			});
						
			selector.popover('show');
			selector.data("ip2geo-loaded", "success");
		}, 'json');
		
		return false;
	});
});
</script>

<?php if (NFW::i()->checkPermissions('users', 'insert')) : ?>
<div id="users-insert-dialog" class="modal fade">
	<div class="modal-dialog">
		<div class="modal-content">
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>
				<h4 class="modal-title"><?php echo $Module->lang['New']?></h4>
			</div>
			<div id="body" class="modal-body">
				<form id="users-insert" action="<?php echo $Module->formatURL('insert')?>">
					<?php echo active_field(array('name' => 'username', 'attributes'=>$Module->attributes['username']))?>
					<?php echo active_field(array('name' => 'password', 'name'=>"password", 'desc'=>"Пароль", 'required'=>true, 'maxlength'=>32))?>
					<?php echo active_field(array('name' => 'email', 'attributes'=>$Module->attributes['email']))?>
					<?php echo active_field(array('name' => 'realname', 'attributes'=>$Module->attributes['realname']))?>

					<?php echo isset(NFW::i()->cfg['available_languages']) && !empty(NFW::i()->cfg['available_languages']) ? active_field(array('name' => 'language', 'attributes'=>$Module->attributes['language'])) : ''?>
					
					<?php echo active_field(array('name' => 'country', 'attributes'=>$Module->attributes['country']))?>
			    	<?php echo active_field(array('name' => 'city', 'attributes'=>$Module->attributes['city']))?>
					<?php echo active_field(array('name' => 'group_id', 'attributes'=>$Module->attributes['group_id']))?>
				</form>
			</div>
			<div class="modal-footer">
				<button id="users-insert-submit" type="button" class="btn btn-primary"><span class="fa fa-save"></span> <?php echo NFW::i()->lang['Save changes']?></button>
				<button type="button" class="btn btn-default" data-dismiss="modal"><?php echo NFW::i()->lang['Close']?></button>
			</div>
		</div>
	</div>
</div>
<?php endif; ?>

<div id="custom-filters" style="display: none;">
	<div style="float: left;">
		<?php if (NFW::i()->checkPermissions('users', 'insert')) : ?>
		<button id="users-insert" class="btn btn-primary"><span class="fa fa-user-plus"></span> <?php echo $Module->lang['New']?></button>
		<?php endif; ?>
		
		<select id="user_filter" class="form-control" style="width: 200px;">
			<option value="all">All</option>
			<option value="unverified">Unverified</option>
			<option value="admins">Admins</option>
		</select>
	</div>
</div>
<table id="users" class="table table-striped">
	<thead>
		<tr>
			<th><?php echo $Module->lang['Username']?></th>
			<th>Roles</th>
			<th><?php echo $Module->lang['Realname']?></th>
			<th><?php echo $Module->lang['Attributes']['country']?></th>
			<th>E-mail</th>
			<th><?php echo $Module->lang['Registered']?></th>
			<th>IP</th>
			<th>Admin</th>
			<th>Unverified</th>
		</tr>
	</thead>
	<tbody>
<?php 
	foreach ($records as $record) {
		$location = array();
		if ($record['city']) $location[] = $record['city']; 
		if ($record['country']) $location[] = $record['country'];

		$username = htmlspecialchars($record['username']);
		$bannedAttr = $record['is_blocked'] ? ' title="Banned" style="text-decoration: line-through;"' : '';
?>
			<tr>
				<td><?php echo NFW::i()->checkPermissions('users', 'update') ? '<a href="'.$Module->formatURL('update').'&record_id='.$record['id'].'"'.$bannedAttr.'>'.$username.'</a>' : '<span'.$bannedAttr.'>'.$username.'</span>'?></td>
				<td><?php if (!empty($record['_managed_events_count'])) { ?><span class="label label-default" data-managed-events-tooltip title="<?php echo $record['_managed_events_tooltip']; ?>"><?php echo intval($record['_managed_events_count']); ?></span> <?php } ?><?php foreach ($record['_roles'] as $role) { ?><span class="label <?php echo $role['inherited'] ? 'label-default' : 'label-info' ?>"<?php if ($role['inherited']) { ?> title="From group <?php echo htmlspecialchars($role['group_name'], ENT_QUOTES, 'UTF-8') ?>"<?php } ?>><?php echo htmlspecialchars($role['role']) ?></span> <?php } ?></td>
				<td><?php echo htmlspecialchars($record['realname']); ?></td>
				<td><?php echo htmlspecialchars(implode(' / ', $location)); ?></td>
				<td><?php echo htmlspecialchars($record['email']); ?></td>
				<td data-order="<?php echo intval($record['registered'])?>"><?php echo date('d.m.Y', intval($record['registered']))?></td>
				<td><?php echo htmlspecialchars($record['registration_ip'])?> <a href="#" role="ip2geo" data-ip="<?php echo htmlspecialchars($record['registration_ip'], ENT_QUOTES, 'UTF-8')?>"><span class="glyphicon glyphicon-question-sign"></span></a></td>
				<td><?php echo $record['_is_admin'] ? '1' : '0'?></td>
				<td><?php echo $record['_is_unverified'] ? '1' : '0'?></td>
			</tr>
		<?php } ?>
</tbody></table>
