// Preview iframe includes the legacy admin.js without Bootstrap 3 jQuery plugins
if (window.self !== window.top && window.jQuery && typeof window.jQuery.fn.tooltip !== 'function') {
    window.jQuery.fn.tooltip = function () { return this; };
}

function UpdateHeaderUnread(cnt) {
    document.querySelectorAll("#head-activity-badge").forEach(badge => {
        switch (cnt) {
            case 0:
                badge.remove();
                break;
            default:
                badge.innerText = cnt > 99 ? '99+' : cnt;
        }
    });
}
