<?php /** Campos que os formulários de contato dividem. $value e $phone_help vêm da página. */ ?>
<?php if ($error): ?><p class="notice" role="alert"><?= $e($error) ?></p><?php endif; ?>
<label>Seu nome<input name="name" value="<?= $value('name') ?>" maxlength="120" autocomplete="name" required></label>
<label>E-mail<input type="email" name="email" value="<?= $value('email') ?>" maxlength="190" autocomplete="email" required></label>
<label>WhatsApp <em>opcional</em><input type="tel" name="phone" value="<?= $value('phone') ?>" maxlength="20" autocomplete="tel-national" placeholder="DDD e número"></label>
<label class="trap" aria-hidden="true">Não preencha<input name="site" tabindex="-1" autocomplete="off"></label>
