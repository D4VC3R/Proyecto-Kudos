<?php

return [
    // La caché solo guarda arrays, cadenas y números, así que no se deja deserializar ningún objeto: si se filtrara
    // APP_KEY o alguien pudiera escribir en Redis o en la tabla de caché, un objeto manipulado no llegaría a ejecutar
    // código al leerse. Si algún día se cachea un objeto, su clase tiene que añadirse aquí como lista.
    'serializable_classes' => false,
];
