<?php

namespace Tests\Unit\Catalog\Support;

use App\Catalog\Support\Qid;
use PHPUnit\Framework\TestCase;

class QidTest extends TestCase
{
    public function test_is_valid(): void
    {
        $this->assertTrue(Qid::isValid('Q42'));

        foreach (['Q0', 'q42', 'P31', 'Q42 ', null, 42] as $invalid) {
            $this->assertFalse(Qid::isValid($invalid), var_export($invalid, true));
        }
    }

    public function test_from_entity_uri(): void
    {
        $this->assertSame('Q90', Qid::fromEntityUri('http://www.wikidata.org/entity/Q90'));
        $this->assertNull(Qid::fromEntityUri('http://www.wikidata.org/entity/P31'));
        $this->assertNull(Qid::fromEntityUri(null));
    }
}
