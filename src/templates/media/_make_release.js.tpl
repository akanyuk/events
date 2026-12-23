function generateRelease(source) {
    const card = source.is('form');
    const button = card ? source.find(':submit') : source;
    if (button.prop('disabled')) {
        return;
    }

    const original = button.html();
    const title = button.attr('title') || '';
    const link = source.find('#permanent-link');
    const remove = source.find('#media-remove-release');
    const rebuilding = link.find('a').length > 0;
    const data = card ? source.serialize() : {};
    button.next('.release-status').remove();
    const status = $('<div class="release-status" role="status"></div>').insertAfter(button);

    function disable(disabled) {
        button.prop('disabled', disabled).toggleClass('disabled', disabled)
            .attr('aria-disabled', String(disabled));
        source.find('[name="release_basename"]').prop('disabled', disabled);
    }

    disable(true);
    link.find('a').removeAttr('href');
    remove.prop('disabled', true);
    button.attr('title', 'Generating archive...').html('<span class="fa fa-spinner fa-spin" aria-hidden="true"></span>');
    if (card) {
        button.append(' Generating archive...');
    } else {
        button.attr('aria-label', 'Generating archive...');
    }

    function restoreButton() {
        button.html(original).attr('title', title).removeAttr('aria-label');
    }

    function failed(reason) {
        restoreButton();
        if (rebuilding) {
            link.empty();
            remove.hide();
        }
        if (reason) {
            disable(false);
            status.addClass('text-danger').text(reason + (rebuilding ? ' Refresh the page to check the previous archive.' : ''));
        } else {
            status.addClass('text-warning').text('Archive status unknown. Refresh the page to check.');
        }
    }

    $.ajax({
        url: '<?php echo NFW::i()->base_path ?>admin/works_media?action=make_release&record_id=' + source.data('id'),
        type: 'POST',
        data: data,
        dataType: 'json'
    }).done(function (response) {
        let url;
        try {
            url = response && response.result === 'success' && typeof response.url === 'string' && decodeURIComponent(response.url);
        } catch (error) {
            return failed();
        }
        if (!url || !/^https?:\/\//i.test(url)) {
            return failed();
        }
        restoreButton();
        disable(false);
        if (card) {
            link.empty().append($('<a>').attr('href', url).text(url));
            remove.prop('disabled', false).show();
            status.addClass('text-success').text('Archive ready.');
            loadActivity();
        } else {
            button.removeClass('make-release-link btn-default').addClass('btn-success')
                .attr({href: url, title: 'Archive ready.'});
        }
    }).fail(function (xhr) {
        const errors = xhr.responseJSON && xhr.responseJSON.errors;
        failed(errors && typeof errors.general === 'string' && errors.general);
    });
}

$('#make-release').on('submit', function (event) {
    event.preventDefault();
    generateRelease($(this));
});
$('.make-release-link').on('click', function (event) {
    if ($(this).hasClass('make-release-link')) {
        event.preventDefault();
        generateRelease($(this));
    }
});
