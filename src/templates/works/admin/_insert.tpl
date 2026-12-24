<div id="works-insert-dialog" class="modal fade">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-hidden="true">&times;</button>
                <h4 class="modal-title">Insert work</h4>
            </div>
            <div class="modal-body">
                <form action="<?php echo $Module->formatURL('insert') . '&event_id=' . $event['id'] ?>">
                    <?php echo active_field(array('name' => 'competition_id', 'attributes' => $Module->attributes['competition_id'], 'labelCols' => '2')) ?>
                    <?php echo active_field(array('name' => 'title', 'attributes' => $Module->attributes['title'], 'labelCols' => '2')) ?>
                    <?php echo active_field(array('name' => 'author', 'attributes' => $Module->attributes['author'], 'labelCols' => '2')) ?>
                    <?php echo active_field(array('name' => 'platform', 'attributes' => $Module->attributes['platform'], 'labelCols' => '2')) ?>
                </form>
            </div>
            <div class="modal-footer">
                <button id="works-insert-submit" type="button"
                        class="btn btn-primary"><?php echo htmlspecialchars($lang_admin_works['saveChanges']) ?></button>
            </div>
        </div>
    </div>
</div>

