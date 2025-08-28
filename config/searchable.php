<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Predefined Operators
    |--------------------------------------------------------------------------
    | Each operator is a callback that takes $value and returns ['op' => ..., 'val' => ...]
    */
    
    'default' => 'eq',
    'operators' => [
        'eq'     => ['type' => 'basic', 'op' => '='],
        'not_eq' => ['type' => 'basic', 'op' => '!='],
        'lt'     => ['type' => 'basic', 'op' => '<'],
        'lte'    => ['type' => 'basic', 'op' => '<='],
        'gt'     => ['type' => 'basic', 'op' => '>'],
        'gte'    => ['type' => 'basic', 'op' => '>='],

        'cont'  => ['type' => 'like', 'pattern' => '%{val}%'],
        'start' => ['type' => 'like', 'pattern' => '{val}%'],
        'end'   => ['type' => 'like', 'pattern' => '%{val}'],
        'like'  => ['type' => 'like', 'pattern' => '{val}'],

        'in'          => ['type' => 'in'],
        'not_in'      => ['type' => 'not_in'],
        'between'     => ['type' => 'between'],
        'not_between' => ['type' => 'not_between'],

        'null'     => ['type' => 'null'],
        'not_null' => ['type' => 'not_null'],
        'present'  => ['type' => 'present'],
        'blank'    => ['type' => 'blank'],

        // Date / Time
        'year'         => ['type' => 'raw', 'sql' => 'YEAR({col}) = ?'],
        'month'        => ['type' => 'raw', 'sql' => 'MONTH({col}) = ?'],
        'date'         => ['type' => 'raw', 'sql' => 'DATE({col}) = ?'],
        'before_today' => ['type' => 'raw', 'sql' => 'DATE({col}) < CURDATE()'],
        'after_today'  => ['type' => 'raw', 'sql' => 'DATE({col}) > CURDATE()'],
        'today'        => ['type' => 'raw', 'sql' => 'DATE({col}) = CURDATE()'],

        // Regex
        'regexp'     => ['type' => 'raw', 'sql' => '{col} REGEXP ?'],
        'not_regexp' => ['type' => 'raw', 'sql' => '{col} NOT REGEXP ?'],

        // Soundex / Fulltext
        'soundex'  => ['type' => 'raw', 'sql' => 'SOUNDEX({col}) = SOUNDEX(?)'],
        'fulltext' => ['type' => 'raw', 'sql' => 'MATCH({col}) AGAINST (? IN BOOLEAN MODE)'],
    ]
];
