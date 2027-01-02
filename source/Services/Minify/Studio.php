<?php

use MovesCode\Compress\CSS;
use MovesCode\Compress\JS;

// A compilação é uma etapa explícita de build. Nunca escreva assets durante
// uma requisição web, pois o usuário do servidor pode não ter permissão.
if ((getenv("MOVESOS_ENV") ?: "") === "testing" || getenv("MOVESOS_BUILD_ASSETS") !== "1") return;

$themeRoot = moves_container_path("studio", "default");

$css = new CSS();
// O Studio possui identidade e componentes próprios. Do Organic preservamos
// exclusivamente o CSS do editor de conteúdo.
foreach ([$themeRoot . "/assets/vendor/organic-editor/organic-editor.min.css", $themeRoot . "/assets/css/studio-icons.css", $themeRoot . "/assets/css/admin.css", $themeRoot . "/assets/css/studio-system.css", $themeRoot . "/assets/css/loja.css", $themeRoot . "/assets/css/cms.css", $themeRoot . "/assets/css/painel.css"] as $asset) {
    if (is_file($asset)) $css->add($asset);
}
$cssTarget = $themeRoot . "/assets/studio.min.css";
$css->minify($cssTarget);
chmod($cssTarget, 0664);

$js = new JS();
$js->add($themeRoot . "/assets/js/scripts.js");
$js->add($themeRoot . "/assets/js/cms.js");
$js->add($themeRoot . "/assets/js/home-editor.js");
$js->add($themeRoot . "/assets/js/look-editor.js");
$js->add($themeRoot . "/assets/js/layouts.js");
$js->add($themeRoot . "/assets/js/wheel-editor.js");
$jsTarget = $themeRoot . "/assets/studio.min.js";
$js->minify($jsTarget);
chmod($jsTarget, 0664);
