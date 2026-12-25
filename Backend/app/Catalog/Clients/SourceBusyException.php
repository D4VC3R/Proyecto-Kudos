<?php

namespace App\Catalog\Clients;

use RuntimeException;

/** La fuente está saturada (503 o 429): un job no espera dentro del worker, vuelve a la cola y lo intenta más tarde. */
final class SourceBusyException extends RuntimeException {}
