<?php

return [
    'title' => 'Трошоци',
    'subtitle' => 'Преглед и управување со трошоци',

    // Tabs
    'tab_monthly' => 'Месечен преглед',
    'tab_recurring' => 'Рекурентни трошоци',
    'tab_categories' => 'Категории',

    // Summary
    'total_amount' => 'Вкупен износ',
    'expense_count' => 'Број на трошоци',

    // Fields
    'name' => 'Назив',
    'description' => 'Опис',
    'amount' => 'Износ',
    'date' => 'Датум',
    'category' => 'Категорија',
    'day_of_month' => 'Ден во месец',
    'start_date' => 'Од датум',
    'end_date' => 'До датум',
    'period' => 'Период',
    'no_limit' => 'Без ограничување',
    'status' => 'Статус',
    'actions' => 'Акции',
    'color' => 'Боја',

    // Actions
    'add_expense' => 'Додај трошок',
    'edit_expense' => 'Измени трошок',
    'delete_expense' => 'Избриши трошок',
    'add_expense_description' => 'Додајте нов трошок за овој месец.',
    'edit_expense_description' => 'Изменете ги деталите за трошокот.',
    'delete_expense_confirm' => 'Дали сте сигурни дека сакате да го избришете овој трошок?',

    'add_recurring' => 'Додај рекурентен',
    'edit_recurring' => 'Измени рекурентен трошок',
    'delete_recurring' => 'Избриши рекурентен трошок',
    'add_recurring_description' => 'Додајте нов месечен рекурентен трошок.',
    'edit_recurring_description' => 'Изменете го рекурентниот трошок.',
    'delete_recurring_confirm' => 'Дали сте сигурни дека сакате да го избришете овој рекурентен трошок?',

    'add_category' => 'Додај',
    'delete_category' => 'Избриши категорија',
    'delete_category_confirm' => 'Дали сте сигурни дека сакате да ја избришете оваа категорија?',
    'category_name' => 'Име на категорија',
    'category_account' => 'Конто во книгите',
    'category_account_auto' => 'Автоматски по името (или 449 останати трошоци)',
    'category_account_guessed' => 'Контото е погодено по името — потврдете го (Измени)',
    'category_none_449' => '— без категорија (449 останати трошоци) —',
    'category_name_placeholder' => 'Внесете име...',
    'no_category' => 'Без категорија',

    // Status
    'active' => 'Активен',
    'inactive' => 'Неактивен',

    // Incoming invoices
    'tab_incoming' => 'Влезни фактури',
    'supplier_name' => 'Добавувач',
    'invoice_number' => 'Број на фактура',
    'due_date' => 'Рок за плаќање',
    'paid_date' => 'Датум на плаќање',
    'currency' => 'Валута',
    'notes' => 'Забелешки',
    'status_paid' => 'Платена',
    'status_unpaid' => 'Неплатена',
    'unpaid_total' => 'Неплатен износ',
    'paid_total' => 'Платен износ',
    'unpaid_count' => 'Неплатени',
    'paid_count' => 'Платени',
    'add_incoming' => 'Додај влезна фактура',
    'edit_incoming' => 'Измени влезна фактура',
    'delete_incoming' => 'Избриши влезна фактура',
    'add_incoming_description' => 'Додајте нова влезна фактура од добавувач.',
    'edit_incoming_description' => 'Изменете ги деталите за влезната фактура.',
    'delete_incoming_confirm' => 'Дали сте сигурни дека сакате да ја избришете оваа влезна фактура?',
    'no_incoming' => 'Нема влезни фактури',
    'no_incoming_description' => 'Додајте ја вашата прва влезна фактура за овој месец.',
    'select_client' => 'Изберете клиент (опционално)',
    'no_client' => 'Без клиент',
    'mark_as_paid' => 'Означи платена',
    'mark_as_unpaid' => 'Означи неплатена',

    // Line items
    'line_items' => 'Ставки (опционално)',
    'add_item' => 'Додај ставка',
    'item_description' => 'Опис',
    'quantity' => 'Кол.',
    'unit_price' => 'Цена',
    'tax_rate' => 'ДДВ %',
    'item_total' => 'Вкупно',
    'items_total' => 'Вкупен износ',
    'auto_calculated' => 'Автоматски пресметано од ставки',

    // Spending analysis
    'spending_analysis' => 'Анализа на потрошувачка',
    'occurrence_count' => 'Пати',
    'total_spent' => 'Вкупно потрошено',

    // Spending by category
    'spending_by_category' => 'Трошок по категорија',
    'period_total' => 'Вкупно за периодот',
    'no_spending' => 'Нема трошоци за овој период',
    'no_spending_description' => 'Изберете друг период или додајте трошоци.',

    // Empty states
    'no_expenses' => 'Нема трошоци',
    'no_expenses_description' => 'Додајте го вашиот прв трошок за овој месец.',
    'no_recurring' => 'Нема рекурентни трошоци',
    'no_recurring_description' => 'Додајте месечни трошоци кои автоматски се генерираат.',
    'no_categories' => 'Нема категории',
    'no_categories_description' => 'Додајте категории за организирање на трошоците.',

    // Redesign
    'kpi_expenses' => 'Трошоци во месецот',
    'kpi_entries' => 'внесови',
    'kpi_incoming' => 'Влезни фактури',
    'kpi_invoices' => 'фактури',
    'kpi_overdue' => ':count доспеани, неплатени',
    'kpi_unpaid' => 'неплатени',
    'kpi_recurring' => 'Рекурентни месечно',
    'kpi_active' => 'активни',
    'filter_all' => 'Сите',
    'search_expenses' => 'Барај трошок…',
    'no_match' => 'Нема резултати за овој филтер.',
    'filter_overdue' => 'Доспеани',
    'search_incoming' => 'Барај добавувач или број…',
    'reverse_charge_short' => 'Пренесена обврска',
    'kind_goods' => 'Стока',
    'kind_asset' => 'Основно средство',
    'toggle_paid' => 'Кликни за платено / неплатено',
    'day' => 'ден',
    'recurring_monthly_total' => 'Вкупно активни рекурентни трошоци месечно',
    'edit_category' => 'Измени категорија',
];
