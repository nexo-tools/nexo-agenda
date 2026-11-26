<?php

// Minimal Portuguese validation messages for the rules the app uses today.
return [

    'accepted' => 'Você deve aceitar :attribute.',
    'confirmed' => 'A confirmação de :attribute não confere.',
    'date' => ':attribute não é uma data válida.',
    'email' => ':attribute deve ser um email válido.',
    'exists' => 'O valor de :attribute não é válido.',
    'in' => 'O valor de :attribute não é válido.',
    'integer' => ':attribute deve ser um número inteiro.',
    'lowercase' => ':attribute deve estar em minúsculas.',
    'max' => [
        'numeric' => ':attribute não deve ser maior que :max.',
        'string' => ':attribute não deve passar de :max caracteres.',
    ],
    'min' => [
        'numeric' => ':attribute deve ser pelo menos :min.',
        'string' => ':attribute deve ter pelo menos :min caracteres.',
    ],
    'numeric' => ':attribute deve ser um número.',
    'required' => 'O campo :attribute é obrigatório.',
    'string' => ':attribute deve ser um texto.',
    'unique' => ':attribute já está em uso.',

    'attributes' => [
        'name' => 'nome',
        'email' => 'email',
        'password' => 'senha',
        'business_name' => 'nome do negócio',
        'category' => 'categoria',
        'city' => 'cidade',
        'address' => 'endereço',
        'whatsapp_phone' => 'WhatsApp',
        'description' => 'descrição',
        'brand_color' => 'cor',
        'logo' => 'logo',
        'slug' => 'endereço da página',
        'client_name' => 'nome',
        'client_email' => 'email',
        'client_phone' => 'telefone',
        'client_phone_country' => 'país do telefone',
        'whatsapp_phone_country' => 'país do WhatsApp',
        'note' => 'observação',
        'type' => 'tipo',
        'message' => 'mensagem',
        'blocks.*.*.start' => 'início',
        'blocks.*.*.end' => 'fim',
    ],

];
