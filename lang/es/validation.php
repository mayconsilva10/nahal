<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mensajes de validación (es)
    |--------------------------------------------------------------------------
    |
    | Frases cortas que dicen cómo resolver el problema.
    |
    */

    'accepted' => 'Confirma :attribute para continuar.',
    'after' => 'Indica en :attribute una fecha posterior a :date.',
    'after_or_equal' => 'Indica en :attribute una fecha igual o posterior a :date.',
    'before' => 'Indica en :attribute una fecha anterior a :date.',
    'before_or_equal' => 'Indica en :attribute una fecha igual o anterior a :date.',
    'boolean' => 'Elige sí o no en :attribute.',
    'between' => [
        'numeric' => 'Indica en :attribute un valor entre :min y :max.',
        'string' => 'Usa entre :min y :max caracteres en :attribute.',
    ],
    'current_password' => 'Esta no es la contraseña que usas hoy. Revisa e inténtalo de nuevo.',
    'confirmed' => 'La confirmación de :attribute no coincide.',
    'date' => 'Indica una fecha válida en :attribute.',
    'date_format' => 'Usa el formato :format en :attribute.',
    'decimal' => 'Indica :attribute con :decimal decimales.',
    'different' => ':Attribute y :other deben ser diferentes.',
    'digits' => 'Indica :attribute con :digits dígitos.',
    'digits_between' => 'Indica :attribute con :min a :max dígitos.',
    'email' => 'Indica un correo válido, como nombre@ejemplo.com.',
    'exists' => 'Elige una opción válida en :attribute.',
    'file' => 'Envía un archivo en :attribute.',
    'filled' => 'Completa :attribute.',
    'gt' => [
        'numeric' => 'Indica en :attribute un valor mayor que :value.',
        'string' => 'Usa más de :value caracteres en :attribute.',
    ],
    'gte' => [
        'numeric' => 'Indica en :attribute un valor igual o mayor que :value.',
        'string' => 'Usa al menos :value caracteres en :attribute.',
    ],
    'image' => 'Envía una imagen en :attribute.',
    'in' => 'Elige una opción válida en :attribute.',
    'integer' => 'Indica un número entero en :attribute.',
    'lt' => [
        'numeric' => 'Indica en :attribute un valor menor que :value.',
    ],
    'lte' => [
        'numeric' => 'Indica en :attribute un valor igual o menor que :value.',
    ],
    'max' => [
        'array' => 'Elige como máximo :max elementos en :attribute.',
        'file' => 'El archivo de :attribute debe tener hasta :max KB.',
        'numeric' => 'Indica en :attribute un valor de hasta :max.',
        'string' => 'Usa como máximo :max caracteres en :attribute.',
    ],
    'mimes' => 'Envía en :attribute un archivo del tipo: :values.',
    'min' => [
        'array' => 'Elige al menos :min elementos en :attribute.',
        'file' => 'El archivo de :attribute debe tener al menos :min KB.',
        'numeric' => 'Indica en :attribute un valor de al menos :min.',
        'string' => 'Usa al menos :min caracteres en :attribute.',
    ],
    'not_in' => 'Elige otra opción en :attribute.',
    'numeric' => 'Indica un número en :attribute.',
    'password' => [
        'letters' => 'La contraseña debe tener al menos una letra.',
        'mixed' => 'La contraseña debe tener letras mayúsculas y minúsculas.',
        'numbers' => 'La contraseña debe tener al menos un número.',
        'symbols' => 'La contraseña debe tener al menos un símbolo.',
        'uncompromised' => 'Esa contraseña es muy común. Elige otra.',
    ],
    'regex' => 'El formato de :attribute no es válido.',
    'required' => 'Completa :attribute.',
    'required_if' => 'Completa :attribute.',
    'required_unless' => 'Completa :attribute.',
    'required_with' => 'Completa :attribute.',
    'required_without' => 'Completa :attribute.',
    'same' => ':Attribute y :other deben ser iguales.',
    'size' => [
        'numeric' => 'Indica en :attribute el valor :size.',
        'string' => 'Usa :size caracteres en :attribute.',
    ],
    'string' => 'Indica un texto en :attribute.',
    'unique' => 'Ya existe un registro con este :attribute.',
    'uploaded' => 'No se pudo enviar :attribute. Inténtalo de nuevo.',
    'url' => 'Indica una dirección válida en :attribute.',

    'custom' => [],

    'attributes' => [
        'name' => 'nombre',
        'email' => 'correo',
        'password' => 'contraseña',
        'current_password' => 'contraseña actual',
        'password_confirmation' => 'confirmación de la contraseña',
        'phone' => 'teléfono',
        'address' => 'dirección',
        'city' => 'ciudad',
        'description' => 'descripción',
        'price' => 'precio',
        'date' => 'fecha',
        'time' => 'hora',
    ],

];
