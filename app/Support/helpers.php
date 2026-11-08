<?php

if (!function_exists('doc_label')) {
    /** Ознака на документ на јазикот на документот што се печати (види App\Support\DocumentLabels) */
    function doc_label(string $mk): string
    {
        return \App\Support\DocumentLabels::t($mk);
    }
}

if (!function_exists('doc_qty')) {
    /** Количина на ставка за печатење: без вишок нули (1 / 1,5 / 0,375) и единица мерка од артиклот */
    function doc_qty($item): string
    {
        $q = (float) $item->quantity;
        $text = rtrim(rtrim(number_format($q, 3, ',', '.'), '0'), ',');
        $unit = is_object($item) && method_exists($item, "article") ? $item->article?->unit : null;

        return $unit ? $text . ' ' . $unit : $text;
    }
}

