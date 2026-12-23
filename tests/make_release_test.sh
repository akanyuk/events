#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
module=src/modules/works_media.php
[[ $(grep -Fc 'if (!@$zip->addFile(' "$module") -ge 2 ]] || { echo 'not ok - unchecked ZIP additions'; exit 1; }
grep -Fq 'if (!@$zip->close()' "$module"
echo 'ok - ZIP writes checked'
page=$(mktemp --suffix=.html)
profile=$(mktemp -d)
trap 'rm -f "$page"; rm -rf "$profile"' EXIT
{
cat <<HTML
<script src="file://$PWD/vendor/akanyuk/nfw/resources/jquery/jquery-1.12.4.js"></script>
<form id="make-release" data-id="1"><span id="permanent-link"><a href="old">old</a></span><button type="button" id="media-remove-release"></button><input name="release_basename" value="test"><button type="submit">Generate release archive</button></form>
<a class="make-release-link" data-id="2"><span class="fa fa-download"></span></a>
<a class="make-release-link" data-id="3"><span class="fa fa-download"></span></a>
<script>
let pending, calls = 0;
function loadActivity() {}
\$.ajax = () => { calls++; pending = \$.Deferred(); return pending; };
HTML
sed 's/<?php .*?>//g' src/templates/media/_make_release.js.tpl
cat <<'HTML'
const form = $('#make-release'), button = form.find(':submit'), row = $('.make-release-link').first();
function check(ok) { if (!ok) throw Error('failed'); }
button.prop('disabled', true);
form.trigger('submit');
check(calls === 0);
button.prop('disabled', false);
form.trigger('submit').trigger('submit');
check(calls === 1 && button.prop('disabled') && button.text().includes('Generating archive...'));
check($('#media-remove-release').prop('disabled') && !$('#permanent-link a[href]').length);
pending.reject({status:400,responseJSON:{errors:{general:'Bad <b>file</b>'}}});
check(form.text().includes('Bad <b>file</b>') && !button.prop('disabled'));
form.trigger('submit');
pending.resolve({result:'success',url:'https%3A%2F%2Fexample.org%2Fa.zip'});
check(form.text().includes('Archive ready.') && $('#permanent-link a').attr('href') === 'https://example.org/a.zip');
row.click().click();
check(calls === 3 && row.find('.fa-spinner').length && !button.prop('disabled'));
pending.reject({status:400,responseJSON:{errors:{general:'Failed'}}});
check(document.body.textContent.includes('Failed') && !row.find('.fa-spinner').length);
row.click();
pending.resolve({result:'success',url:'https://example.org/b.zip'});
check(row.hasClass('btn-success') && row.attr('title') === 'Archive ready.');
form.trigger('submit');
pending.reject({status:0});
form.trigger('submit');
check(calls === 5 && button.prop('disabled') && !form.find('.fa-spinner').length && form.text().includes('Archive status unknown.'));
const other = $('[data-id=3]');
other.click();
pending.resolve({result:'success',url:'%bad'});
other.click();
check(calls === 6 && other.attr('aria-disabled') === 'true' && other.next().text().includes('Archive status unknown.'));
document.body.setAttribute('data-result','passed');
</script>
HTML
} > "$page"
chromium --headless --disable-gpu --user-data-dir="$profile" --dump-dom "file://$page" > "$profile/result"
grep -q '<body data-result="passed"' "$profile/result"
echo 'ok - release UI in Chromium'
