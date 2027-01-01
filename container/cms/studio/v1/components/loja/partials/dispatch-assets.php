<?php foreach (['css', 'js'] as $kind): $path = "/assets/{$kind}/dispatch.{$kind}"; $link = themeStudio($path, 'default') . '?v=' . filemtime(moves_container_path('studio', 'default') . $path);
    echo $kind === 'css' ? "<link rel=\"stylesheet\" href=\"{$link}\">" : "<script src=\"{$link}\" defer></script>";
endforeach; ?>
