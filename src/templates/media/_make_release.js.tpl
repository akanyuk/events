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
    const previousUrl = link.find('a').attr('href');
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
        if (reason) {
            disable(false);
            if (previousUrl) {
                link.find('a').attr('href', previousUrl);
                remove.prop('disabled', false).show();
            }
            status.addClass('text-danger').text(reason);
        } else {
            if (previousUrl) {
                link.empty();
                remove.hide();
            }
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
        const warnings = Array.isArray(response.warnings) ? response.warnings : [];
        const message = warnings.length ? 'Archive ready with warnings.' : 'Archive ready.';
        if (warnings.length) {
            status.addClass('text-warning').text(message);
            const list = $('<ul>').css('overflow-wrap', 'anywhere').appendTo(status);
            warnings.forEach(warning => $('<li>').text(warning).appendTo(list));
        } else if (card) {
            status.addClass('text-success').text(message);
        }
        if (card) {
            link.empty().append($('<a>').attr('href', url).text(url));
            remove.prop('disabled', false).show();
            loadActivity();
        } else {
            button.removeClass('make-release-link btn-default').addClass(warnings.length ? 'btn-warning' : 'btn-success')
                .attr({href: url, title: message});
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
