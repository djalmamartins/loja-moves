<?php

declare(strict_types=1);

namespace Source\Support;

/** Mantém a formatação de um texto e tira o que executa código. */
final class SafeHtml
{
    public static function clean(string $html): string
    {
        $html = strip_tags($html, '<p><br><strong><b><em><i><u><ul><ol><li><h2><h3><h4><a><table><thead><tbody><tr><th><td><blockquote>');
        if (trim($html) === '') {
            return '';
        }
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        foreach ((new \DOMXPath($document))->query('//@*') as $attribute) {
            $safe = $attribute->nodeName === 'href' && preg_match('~^(https?://|/|mailto:)~i', trim($attribute->nodeValue));
            if (!$safe) {
                $attribute->ownerElement->removeAttribute($attribute->nodeName);
            }
        }
        $clean = '';
        foreach ($document->getElementsByTagName('div')->item(0)->childNodes as $node) {
            $clean .= $document->saveHTML($node);
        }
        return $clean;
    }
}
