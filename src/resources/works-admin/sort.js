function initWorksSort(root, config, refresh) {
    const $root = $(root);
    const labels = {cancel: 'Cancel', saveOrder: 'Save order', up: 'Move up', down: 'Move down', failed: 'Failed'};
    const voters = '.wa-row[data-voting="1"]';

    $root.on('click', '.wa-sort', function (event) {
        event.preventDefault();
        if ($root.is('.wa-busy, .wa-sorting')) return;

        const trigger = this, $group = $(trigger).closest('.wa-group');
        const $rows = $group.children('.wa-row'), $voters = $rows.filter(voters);
        if (!$voters.length) return;

        const scroll = window.scrollY;
        const $locked = $root.find('.wa-toolbar, .wa-group').not($group)
            .add($voters.children()).add($group.children('.wa-compo').children()).not('[inert]');
        const $numbers = $voters.find('.wa-num');
        const originalNumbers = $numbers.map(function () { return this.textContent; }).get();
        const originalHidden = $rows.map(function () { return this.hidden; }).get();
        $root.addClass('wa-sorting');
        $locked.attr('inert', '');
        $group.addClass('wa-ordering');
        $rows.not(voters).prop('hidden', true);
        $voters.prop('hidden', false);

        const $actions = $('<div class="wa-order-actions">').appendTo($group.children('.wa-compo'));
        const $error = $('<span role="alert" class="text-danger">').appendTo($actions);
        const $cancel = $('<button type="button" class="btn btn-default wa-cancel-order">').text(labels.cancel).appendTo($actions);
        const $save = $('<button type="button" class="btn btn-primary wa-save-order">').text(labels.saveOrder).appendTo($actions);
        $voters.prepend('<span class="wa-grip fas fa-grip-vertical" aria-hidden="true"></span>');
        const $moves = $('<div class="wa-order-moves">');
        ['up', 'down'].forEach(function (direction) {
            $('<button type="button" class="btn btn-default btn-sm">')
                .attr('aria-label', labels[direction]).addClass('wa-move-' + direction)
                .append('<i aria-hidden="true" class="fas fa-arrow-' + direction + '"></i>').appendTo($moves);
        });
        $voters.append($moves);

        function renumber() {
            $group.children(voters).each(function (index) {
                $(this).find('.wa-num').text(index + 1);
                $(this).find('.wa-move-up').prop('disabled', index === 0);
                $(this).find('.wa-move-down').prop('disabled', index === $voters.length - 1);
            });
        }
        renumber();
        $group.sortable({items: '> ' + voters, handle: '.wa-grip', axis: 'y', update: renumber});
        $group.on('click.worksOrder', '.wa-order-moves button', function () {
            const $row = $(this).closest('.wa-row');
            if ($(this).hasClass('wa-move-up')) $row.insertBefore($row.prevAll(voters).first());
            else $row.insertAfter($row.nextAll(voters).first());
            renumber();
            (this.disabled ? $row.find('.wa-order-moves button:enabled')[0] : this).focus();
            $row[0].scrollIntoView({block: 'nearest'});
        });
        $cancel[0].focus({preventScroll: true});

        $cancel.on('click', function () {
            $group.sortable('destroy').off('.worksOrder').removeClass('wa-ordering');
            $actions.remove();
            $voters.children('.wa-grip, .wa-order-moves').remove();
            $numbers.text(function (index) { return originalNumbers[index]; });
            $group.append($rows);
            $rows.each(function (index) { this.hidden = originalHidden[index]; });
            $locked.removeAttr('inert');
            $root.removeClass('wa-sorting');
            refresh();
            trigger.focus({preventScroll: true});
            window.scrollTo(0, scroll);
        });

        function failed(response) {
            $group.sortable('enable');
            $actions.add($voters).removeAttr('inert');
            $error.text(response && response.errors && response.errors.general || labels.failed);
        }
        $save.on('click', function () {
            if ($actions.is('[inert]')) return;
            $error.empty();
            $actions.add($voters).attr('inert', '');
            $group.sortable('disable');
            $.ajax({
                type: 'POST', url: config.sortUrl, dataType: 'json',
                data: {
                    competition_id: $group.attr('data-id'),
                    work: $group.children(voters).map(function () { return this.dataset.id; }).get()
                }
            }).done(function (response) {
                if (!Array.isArray(response) || response.length) return failed(response);
                history.replaceState(Object.assign({}, history.state, {worksY: scroll}), '');
                window.location.reload();
            }).fail(function (xhr) { failed(xhr.responseJSON); });
        });
    });
}
