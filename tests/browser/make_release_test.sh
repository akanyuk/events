#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
page=$(mktemp --suffix=.html)
profile=$(mktemp -d)
trap 'rm -f "$page"; rm -rf "$profile"' EXIT
{
cat <<HTML
<meta charset="utf-8">
<script src="file://$PWD/vendor/akanyuk/nfw/resources/jquery/jquery-1.12.4.js"></script>
<form id="make-release" data-id="1"><span id="permanent-link"><a href="old">old</a></span><button type="button" id="media-remove-release"></button><input name="release_basename" value="test"><button type="submit">Generate release archive</button></form>
<a class="make-release-link" data-id="2"><span class="fa fa-download"></span></a>
<a class="make-release-link" data-id="3"><span class="fa fa-download"></span></a>
<a class="make-release-link btn btn-default" data-id="4" href="#"><span class="fa fa-download"></span></a>
<script>
let pending, calls = 0;
function loadActivity() {}
\$.ajax = () => { calls++; pending = \$.Deferred(); return pending; };
HTML
sed 's/<?php .*?>//g' src/templates/media/_make_release.js.tpl
cat <<'HTML'
const form = $('#make-release'), button = form.find(':submit'), row = $('.make-release-link').first();
function check(ok) { if (!ok) throw Error('failed'); }
const warnings = ['<b>demo</b>.rar — Cannot extract. Included as-is.', 'test.zip — Password required. Included as-is.'];
function checkWarnings(control) {
    const status = control.next('[role=status]');
    check(status.is(':visible') && status.text().includes('Archive ready with warnings.'));
    const items = status.find('li');
    check(items.length === 2 && !items.children().length);
    warnings.forEach((warning, index) => check(items.eq(index).text() === warning));
}
button.prop('disabled', true);
form.trigger('submit');
check(calls === 0);
button.prop('disabled', false);
form.trigger('submit').trigger('submit');
check(calls === 1 && button.prop('disabled') && button.text().includes('Generating archive...'));
check($('#media-remove-release').prop('disabled') && !$('#permanent-link a[href]').length);
pending.reject({status:400,responseJSON:{errors:{general:'Bad <b>file</b>'}}});
check(form.text().includes('Bad <b>file</b>') && !button.prop('disabled'));
check($('#permanent-link a').attr('href') === 'old' && $('#media-remove-release').is(':visible:enabled'));
form.trigger('submit');
pending.resolve({result:'success',url:'https%3A%2F%2Fexample.org%2Fa.zip'});
check(form.text().includes('Archive ready.') && $('#permanent-link a').attr('href') === 'https://example.org/a.zip');
row.click().click();
check(calls === 3 && row.find('.fa-spinner').length && !button.prop('disabled'));
pending.reject({status:400,responseJSON:{errors:{general:'Failed'}}});
check(document.body.textContent.includes('Failed') && !row.find('.fa-spinner').length);
row.click();
pending.resolve({result:'success',url:'https://example.org/b.zip',warnings:[]});
check(row.hasClass('btn-success') && row.attr('title') === 'Archive ready.');
const warned = $('[data-id=4]');
warned.click();
pending.resolve({result:'success',url:'https://example.org/c.zip',warnings});
checkWarnings(warned);
check(warned.hasClass('btn-warning') && !warned.is('.btn-success,.btn-default,.make-release-link'));
check(warned.attr('href') === 'https://example.org/c.zip' && warned.attr('title') === 'Archive ready with warnings.');
form.trigger('submit');
pending.resolve({result:'success',url:'https://example.org/d.zip',warnings});
checkWarnings(button);
check($('#permanent-link a').attr('href') === 'https://example.org/d.zip' && $('#media-remove-release').is(':visible:enabled'));
form.trigger('submit');
pending.reject({status:0});
form.trigger('submit');
check(calls === 7 && button.prop('disabled') && !form.find('.fa-spinner').length && form.text().includes('Archive status unknown.'));
check(!form.find('li,#permanent-link a').length && $('#media-remove-release').is(':hidden'));
const other = $('[data-id=3]');
other.click();
pending.resolve({result:'success',url:'%bad'});
other.click();
check(calls === 8 && other.attr('aria-disabled') === 'true' && other.next().text().includes('Archive status unknown.'));
document.body.setAttribute('data-result','passed');
</script>
HTML
} > "$page"
if ! command -v chromium >/dev/null 2>&1; then echo "skip - Chromium not installed"; exit 77; fi
chromium --headless --disable-gpu --user-data-dir="$profile" --dump-dom "file://$page" > "$profile/result"
grep -q '<body data-result="passed"' "$profile/result"
echo 'ok - release UI in Chromium'
