<?php
/**
 * @var vote $Module
 * @var array $event
 * @var array $unfinishedCompetitions
 */
?>
<script type="text/javascript">
    $(document).ready(function () {
        const table = $('table[id="results"]');
        const calcBy = $('select[id="results-calc-by"]');

        calcBy.change(function () {
            loadTable();
        }).trigger('change');

        const unfinishedCount = <?php echo count($unfinishedCompetitions) ?>;

        $('button[id="save-results"]').click(function () {
            let message = 'Save results with "<?php echo $event['voting_system']?>" calculation permanently to works profiles (for publishing)?';
            if (unfinishedCount > 0) {
                message = 'Voting is not finished for ' + unfinishedCount + ' competition(s). Save results with "<?php echo $event['voting_system']?>" calculation permanently anyway?';
            }

            if (!confirm(message)) {
                return false;
            }

            $.get('<?php echo $Module->formatURL('results') . '&event_id=' . $event['id']?>&part=save-results', function (response) {
                $.jGrowl(response);
            });
        });

        function loadTable() {
            $.get('<?php echo $Module->formatURL('results') . '&event_id=' . $event['id'] ?>&part=list&calc_by=' + calcBy.val(), function (response) {
                table.find('tbody').html(response);
            });
        }
    });
</script>
<style>
    #results td {
        vertical-align: middle;
    }
</style>
<?php if (!empty($unfinishedCompetitions)) { ?>
    <div class="alert alert-warning">
        <strong>Voting is not finished.</strong> Publishing results now may leave the final places out of date.
        <ul style="margin-bottom: 0;">
            <?php foreach ($unfinishedCompetitions as $competition) { ?>
                <li><?php echo htmlspecialchars($competition['title']) ?> — until <?php echo date('d.m.Y H:i', $competition['voting_to']) ?></li>
            <?php } ?>
        </ul>
    </div>
<?php } ?>

<div class="row">
    <div class="col-sm-9 col-md-8 col-lg-5">
        <div class="input-group">
            <select id="results-calc-by" class="form-control">
                <option <?php echo $event['voting_system'] == "avg" ? 'selected="selected"' : '' ?> value="avg">Preview
                    with Avg
                </option>
                <option <?php echo $event['voting_system'] == "iqm" ? 'selected="selected"' : '' ?> value="iqm">Preview
                    with IQM
                </option>
                <option <?php echo $event['voting_system'] == "sum" ? 'selected="selected"' : '' ?> value="sum">Preview
                    with Sum
                </option>
            </select>

            <div class="input-group-btn">
                <button id="save-results" title="Publish results permanently"
                        class="btn btn-success">Save results by <strong><?php echo $event['voting_system'] ?></strong>
                </button>
            </div>
        </div>
    </div>
    <div class="hidden-xs col-sm-3 col-md-4 col-lg-7">
        <a class="btn btn-link"
           href="<?php echo NFW::i()->absolute_path . '/admin/events?action=update&record_id=' . $event['id'] ?>">Change
            voting system</a>
    </div>
</div>

<table id="results" class="table table-striped">
    <thead>
    <tr>
        <th>Score</th>
        <th>#</th>
        <th>Work</th>
    </tr>
    </thead>
    <tbody></tbody>
</table>