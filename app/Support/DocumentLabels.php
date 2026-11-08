<?php

namespace App\Support;

/**
 * Јазик на документите (фактура, профактура, понуда): македонски, англиски или двојазично
 * „МК / EN“ за фактури кон странски купувачи. Шаблоните ги пишуваат ознаките на македонски,
 * а doc_label() ги преведува според јазикот на документот што се печати.
 */
class DocumentLabels
{
    public const LANGUAGES = ['mk', 'en', 'mk_en'];

    private static string $lang = 'mk';

    public const EN = [
        'Рабат' => 'Discount', 'Рабат:' => 'Discount:', 'Вкупно' => 'Total', 'Цена' => 'Price', 'Кол.' => 'Qty', 'Доп. попуст' => 'Add. discount', 'ДДВ' => 'VAT', 'ДДВ:' => 'VAT:',
        'Цена со попуст' => 'Net price', 'Цена со рабат' => 'Net price', 'Опис' => 'Description', 'Клиент' => 'Bill to', 'Забелешки' => 'Notes', 'Забелешка:' => 'Note:',
        'ЕДБ' => 'Tax ID', 'ЕДБ:' => 'Tax ID:', 'Датум' => 'Date', 'Датум:' => 'Date:', 'Опис на понудата' => 'Offer description', 'Износ' => 'Amount',
        'Банкарска сметка' => 'Bank details', 'Меѓузбир' => 'Subtotal', 'Меѓузбир:' => 'Subtotal:', 'Валута:' => 'Currency:', 'Детали' => 'Details', 'Важи до' => 'Valid until',
        'Сметка:' => 'Account:', 'Доспева' => 'Due', 'Вкупна вредност' => 'Total value', 'Фактурирал' => 'Issued by', 'Телефон:' => 'Phone:', 'Тел:' => 'Phone:',
        'Сериски број' => 'Serial no.', 'Рок за плаќање:' => 'Payment terms:', 'Рб' => 'No.', 'Примил' => 'Received by', 'Основа:' => 'Base:',
        'Осн. 5%:' => 'Base 5%:', 'Осн. 18%:' => 'Base 18%:', 'Осн. 10%:' => 'Base 10%:', 'Опис на артикал - услуга' => 'Item / service description', 'Овластено лице' => 'Authorised person',
        'Износ без ДДВ' => 'Amount excl. VAT', 'Заклучно со реден број' => 'Up to line no.', 'Жиро сметка:' => 'Bank account:', 'До' => 'To', 'ДДВ износ' => 'VAT amount',
        'ДДВ 5%:' => 'VAT 5%:', 'ДДВ 18%:' => 'VAT 18%:', 'ДДВ 10%:' => 'VAT 10%:', 'Вкупно со ДДВ' => 'Total incl. VAT', 'Вкупно за наплата денари:' => 'Total due:',
        'Вкупна цена со ДДВ:' => 'Total incl. VAT:', 'Веднаш' => 'Immediately', 'ВКУПНО:' => 'TOTAL:', 'Бр.' => 'No.', 'Плаќање' => 'Payment', 'ден.' => 'MKD',
        'ФАКТУРА' => 'INVOICE', 'ПРОФАКТУРА' => 'PROFORMA INVOICE', 'ПОНУДА' => 'OFFER', 'Датум на доспевање' => 'Due date', 'Вкупна цена' => 'Total price',
        'е-Фактура (УЈП)' => 'e-Invoice (UJP)', 'Примена:' => 'Received:', 'АВАНСНА ФАКТУРА' => 'ADVANCE INVOICE', 'КНИЖНО ОДОБРЕНИЕ' => 'CREDIT NOTE',
        'КНИЖНО ЗАДОЛЖЕНИЕ' => 'DEBIT NOTE', 'СТОРНО ФАКТУРА' => 'STORNO INVOICE', 'Повикување на број:' => 'Payment reference:', 'Противвредност во денари' => 'Equivalent in MKD',
        'по курс на НБРМ' => 'at NBRM rate', 'Одбиен аванс' => 'Advance deducted', 'За плаќање' => 'Amount due', 'Кон фактура' => 'For invoice', 'Држава:' => 'Country:', 'Вкупно за наплата:' => 'Total due:', 'Валута (рок):' => 'Due date:', 'Купувач:' => 'Buyer:', 'ДДВ број:' => 'VAT ID:',
        // Законски блок (ЗДДВ чл. 53)
        'Место на издавање:' => 'Place of issue:', 'Датум на промет:' => 'Date of supply:', 'ДДВ број на издавачот:' => 'Supplier VAT ID:',
        'ЕДБ на издавачот:' => 'Supplier tax ID:', 'ЕМБС:' => 'Company reg. no.:', 'Стапка' => 'Rate', 'Основица' => 'Tax base', 'основица' => 'base',
        'вкупно' => 'total', 'Осн.' => 'Base', 'НАЦРТ' => 'DRAFT',
        'НАЦРТ — не е издадена фактура и нема важност на сметководствена исправа' => 'DRAFT — not an issued invoice, not valid as an accounting document',
    ];

    public static function use(?string $lang): void
    {
        self::$lang = in_array($lang, self::LANGUAGES, true) ? $lang : 'mk';
    }

    public static function lang(): string
    {
        return self::$lang;
    }

    public static function t(string $mk): string
    {
        $en = self::EN[$mk] ?? null;
        // „Валута“ во формалниот шаблон е рокот за плаќање (македонски термин), не валутата на парите
        $mk = $mk === 'Валута (рок):' ? 'Валута:' : $mk;

        return match (true) {
            !$en || self::$lang === 'mk' => $mk,
            self::$lang === 'en' => $en,
            default => $mk . ' / ' . $en,
        };
    }
}
