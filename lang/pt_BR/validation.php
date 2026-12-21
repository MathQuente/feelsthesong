<?php

/** Only the rules the public routes use; the admin panel brings its own translations. */
return [
    'array' => 'O campo :attribute deve ser uma lista.',
    'in' => 'O valor escolhido em :attribute não é válido.',
    'integer' => 'O campo :attribute deve ser um número inteiro.',
    'max' => [
        'array' => 'O campo :attribute não pode ter mais de :max itens.',
        'numeric' => 'O campo :attribute não pode ser maior que :max.',
        'string' => 'O campo :attribute não pode ter mais de :max caracteres.',
    ],
    'min' => [
        'string' => 'O campo :attribute precisa de pelo menos :min caracteres.',
    ],
    'present' => 'O campo :attribute precisa ser enviado.',
    'required' => 'Preencha o campo :attribute.',
    'string' => 'O campo :attribute deve ser um texto.',
    'attributes' => [
        'nickname' => 'apelido',
    ],
];
