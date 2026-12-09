<?php

/*
 * Laravel's own validation messages in Hungarian (Sprint 5, U10), for the rules the app checks
 * without a message of its own. A rule missing here falls back to Laravel's English line.
 */
return [
    'accepted' => 'A(z) :attribute mezőt el kell fogadni.',
    'after' => 'A(z) :attribute :date utáni dátum kell legyen.',
    'after_or_equal' => 'A(z) :attribute nem lehet korábbi, mint :date.',
    'alpha_num' => 'A(z) :attribute csak betűket és számokat tartalmazhat.',
    'array' => 'A(z) :attribute mező lista kell legyen.',
    'before' => 'A(z) :attribute :date előtti dátum kell legyen.',
    'before_or_equal' => 'A(z) :attribute nem lehet későbbi, mint :date.',
    'between' => [
        'array' => 'A(z) :attribute :min és :max közötti elemet tartalmazhat.',
        'file' => 'A(z) :attribute mérete :min és :max kilobájt között lehet.',
        'numeric' => 'A(z) :attribute :min és :max között lehet.',
        'string' => 'A(z) :attribute hossza :min és :max karakter között lehet.',
    ],
    'boolean' => 'A(z) :attribute mező csak igaz vagy hamis lehet.',
    'confirmed' => 'A(z) :attribute megerősítése nem egyezik.',
    'current_password' => 'A jelszó hibás.',
    'date' => 'A(z) :attribute nem érvényes dátum.',
    'different' => 'A(z) :attribute és a(z) :other nem lehet azonos.',
    'digits' => 'A(z) :attribute :digits számjegyből kell álljon.',
    'email' => 'A(z) :attribute érvényes e-mail-cím kell legyen.',
    'exists' => 'A kiválasztott :attribute érvénytelen.',
    'file' => 'A(z) :attribute fájl kell legyen.',
    'image' => 'A(z) :attribute kép kell legyen.',
    'in' => 'A kiválasztott :attribute érvénytelen.',
    'integer' => 'A(z) :attribute egész szám kell legyen.',
    'max' => [
        'array' => 'A(z) :attribute legfeljebb :max elemet tartalmazhat.',
        'file' => 'A(z) :attribute legfeljebb :max kilobájt lehet.',
        'numeric' => 'A(z) :attribute legfeljebb :max lehet.',
        'string' => 'A(z) :attribute legfeljebb :max karakter lehet.',
    ],
    'mimes' => 'A(z) :attribute ilyen típusú fájl lehet: :values.',
    'min' => [
        'array' => 'A(z) :attribute legalább :min elemet kell tartalmazzon.',
        'file' => 'A(z) :attribute legalább :min kilobájt kell legyen.',
        'numeric' => 'A(z) :attribute legalább :min kell legyen.',
        'string' => 'A(z) :attribute legalább :min karakter kell legyen.',
    ],
    'numeric' => 'A(z) :attribute szám kell legyen.',
    'regex' => 'A(z) :attribute formátuma érvénytelen.',
    'required' => 'A(z) :attribute mező kitöltése kötelező.',
    'required_if' => 'A(z) :attribute mező kitöltése kötelező, ha a(z) :other értéke :value.',
    'required_with' => 'A(z) :attribute mező kitöltése kötelező, ha a(z) :values meg van adva.',
    'same' => 'A(z) :attribute és a(z) :other egyezzen.',
    'size' => [
        'array' => 'A(z) :attribute :size elemet kell tartalmazzon.',
        'file' => 'A(z) :attribute :size kilobájt kell legyen.',
        'numeric' => 'A(z) :attribute :size kell legyen.',
        'string' => 'A(z) :attribute :size karakter kell legyen.',
    ],
    'string' => 'A(z) :attribute szöveg kell legyen.',
    'unique' => 'A(z) :attribute már foglalt.',
    'uploaded' => 'A(z) :attribute feltöltése nem sikerült.',
    'url' => 'A(z) :attribute érvényes webcím kell legyen.',

    'attributes' => [
        'email' => 'e-mail-cím',
        'file' => 'fájl',
        'name' => 'név',
        'neptun_code' => 'Neptun-kód',
        'password' => 'jelszó',
        'points' => 'pont',
        'title' => 'cím',
    ],
];
