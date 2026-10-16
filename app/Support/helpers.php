<?php

if (!function_exists('doc_label')) {
    /** Ознака на документ на јазикот на документот што се печати (види App\Support\DocumentLabels) */
    function doc_label(string $mk): string
    {
        return \App\Support\DocumentLabels::t($mk);
    }
}
