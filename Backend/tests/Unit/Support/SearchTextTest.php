<?php

namespace Tests\Unit\Support;

use App\Support\SearchText;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class SearchTextTest extends TestCase
{
    #[TestWith(['Shin Chan: La INVASIÓN', ['shin chan la invasion']])]
    #[TestWith(['Spider-Man', ['spider man', 'spiderman']])]
    #[TestWith(['Ocean’s Eleven', ['ocean s eleven', 'oceans eleven', 'oceans 11']])]
    #[TestWith(['Doce hombres sin piedad', ['doce hombres sin piedad', '12 hombres sin piedad']])]
    #[TestWith(['Rocky II', ['rocky ii', 'rocky 2']])]
    #[TestWith(['Alien³', ['alien3']])]
    #[TestWith(['千と千尋の神隠し', ['千と千尋の神隠し']])]
    #[TestWith(['%_\\', []])]
    public function test_da_las_formas_de_escribir_un_titulo(string $title, array $variants): void
    {
        $this->assertSame($variants, SearchText::variants($title));
    }

    #[TestWith(['Un perro andaluz'])]
    #[TestWith(['X Men'])]
    #[TestWith(['V de Vendetta'])]
    #[TestWith(['Yo i robot'])]
    public function test_no_convierte_en_cifras_lo_que_no_numera(string $title): void
    {
        $this->assertSame([mb_strtolower($title)], SearchText::variants($title));
    }

    public function test_el_indice_lleva_una_linea_por_forma_y_no_repite_el_titulo_original(): void
    {
        $this->assertSame("\n rocky ii \n rocky 2 \n", SearchText::index('Rocky II', 'Rocky II'));
        $this->assertSame("\n alien \n", SearchText::index('Alien', null));
        $this->assertSame('', SearchText::index('???', null));
    }
}
