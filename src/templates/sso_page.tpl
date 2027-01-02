<?php
/**
 * @var string $returnUrl
 * @var bool $isBlocked
 */
$langUsers = NFW::i()->getLang('users');
$sceneIdUrl = $sceneIdUrl ?? (NFW::i()->base_path . 'sso?action=sceneid&return_to=' . urlencode($returnUrl));
?>
<div class="row justify-content-center">
    <div class="col-12 col-md-6 col-lg-5">
        <h1 class="h3 mb-3"><?php echo NFW::i()->lang['Authorization'] ?></h1>

        <?php if ($isBlocked): ?>
            <div class="alert alert-warning" role="alert">This account cannot use chat</div>
        <?php else: ?>
            <form onsubmit="ssoLoginSubmit(); return false;">
                <div class="mb-3">
                    <label for="sso-login-username" class="form-label"><?php echo NFW::i()->lang['Login'] ?></label>
                    <input type="text" name="username" id="sso-login-username" required="required" maxlength="64"
                           class="form-control">
                </div>

                <div class="mb-3">
                    <label for="sso-login-password" class="form-label"><?php echo NFW::i()->lang['Password'] ?></label>
                    <input type="password" name="password" id="sso-login-password" required="required" maxlength="64"
                           class="form-control">
                    <div id="sso-login-feedback" class="invalid-feedback"></div>
                </div>

                <div class="mb-4">
                    <button type="submit" class="btn btn-primary"><?php echo NFW::i()->lang['GoIn'] ?></button>
                </div>
            </form>

            <div class="mb-3">
                <a href="<?php echo NFW::i()->base_path ?>users/restore_password"><?php echo $langUsers['Restore password'] ?></a>
            </div>

            <div class="mb-3">
                <a href="<?php echo NFW::i()->base_path ?>users/register"><?php echo $langUsers['Registration'] ?></a>
            </div>

            <div class="mb-5">
                <a id="sso-sceneid" href="<?php echo htmlspecialchars($sceneIdUrl) ?>"><img
                            src="<?php echo NFW::i()->assets("main/SceneID_Icon_200x32.png") ?>"
                            alt="Sign in with SceneID"/></a>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
    async function ssoLoginSubmit() {
        const ssoUsername = document.getElementById('sso-login-username');
        const ssoPassword = document.getElementById('sso-login-password');
        const ssoFeedback = document.getElementById('sso-login-feedback');

        const response = await fetch('?action=login', {
            method: 'POST',
            body: JSON.stringify({
                username: ssoUsername.value,
                password: ssoPassword.value
            }),
            headers: {
                'Content-type': 'application/json; charset=UTF-8'
            }
        });

        if (!response.ok) {
            let errors = {};
            try {
                errors = (await response.json()).errors || {};
            } catch (e) {
                errors = {};
            }

            ssoUsername.classList.add('is-invalid');
            ssoPassword.classList.add('is-invalid');

            ssoFeedback.innerText = errors.general || errors.username || 'Login failed';
            ssoFeedback.className = 'invalid-feedback d-block';

            return;
        }

        window.location = <?php echo json_encode($returnUrl); ?>;
    }
</script>
