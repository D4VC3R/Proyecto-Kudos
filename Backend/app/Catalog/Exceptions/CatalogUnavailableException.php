<?php

namespace App\Catalog\Exceptions;

use RuntimeException;

/** La fuente externa no responde a tiempo, falla o no está configurada (importación bajo demanda). */
final class CatalogUnavailableException extends RuntimeException {}
