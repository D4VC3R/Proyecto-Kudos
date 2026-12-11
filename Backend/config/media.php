<?php

return [
    'max_upload_size' => 5_242_880,
    'allowed_mimes' => ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'],

    // Tope de píxeles (ancho × alto) de los avatares y las imágenes de las propuestas, comprobado leyendo solo la
    // cabecera, antes de decodificar. El peso no basta: un PNG plano de 64 MP pesa 0,19 MB y GD necesita más de
    // 512 MB para abrirlo. 25 MP deja pasar una foto de 24 MP y queda lejos de los 42 MP que aún caben.
    'max_pixels' => 25_000_000,
];
