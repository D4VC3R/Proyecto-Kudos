<?php

namespace App\Catalog\Clients;

use RuntimeException;

/** El buscador de Wikimedia está saturado y ha rechazado la consulta: hay que repetirla más tarde. */
final class WikimediaBusyException extends RuntimeException {}
