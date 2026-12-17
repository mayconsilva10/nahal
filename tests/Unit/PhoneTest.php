<?php

namespace Tests\Unit;

use App\Models\Contact;
use App\Support\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PhoneTest extends TestCase
{
    /**
     * @return array<string, array{string, string, list<string>}>
     */
    public static function nationalNumbers(): array
    {
        return [
            'Brasil, celular' => ['BR', '(19) 99876-5432', ['5519998765432', '551998765432']],
            'Brasil, fixo' => ['BR', '(19) 3234-5678', ['551932345678']],
            'México' => ['MX', '55 1234 5678', ['525512345678', '5215512345678']],
            'Colômbia' => ['CO', '300 123 4567', ['573001234567']],
            'Espanha' => ['ES', '612 34 56 78', ['34612345678']],
        ];
    }

    /**
     * @param  list<string>  $waIds
     */
    #[DataProvider('nationalNumbers')]
    public function test_national_number_is_valid_and_gets_the_country_dial_code(string $country, string $phone, array $waIds): void
    {
        $this->assertTrue(Phone::isValid($phone, $country));
        $this->assertSame($waIds, Phone::waIdCandidates($phone, $country));
        $this->assertSame($waIds[0], Phone::waId($phone, $country));
    }

    public function test_number_with_the_wrong_size_for_the_country_is_invalid(): void
    {
        $this->assertFalse(Phone::isValid('(19) 99876-5432', 'ES'));
        $this->assertFalse(Phone::isValid('612 34 56 78', 'BR'));
        $this->assertFalse(Phone::isValid('300 123 456', 'CO'));
        $this->assertFalse(Phone::isValid('', 'MX'));
    }

    public function test_number_with_plus_keeps_its_own_dial_code(): void
    {
        $this->assertTrue(Phone::isValid('+34 612 34 56 78', 'BR'));
        $this->assertSame(['34612345678'], Phone::waIdCandidates('+34 612 34 56 78', 'BR'));
        $this->assertFalse(Phone::isValid('+123', 'BR'));
    }

    public function test_format_shows_the_national_number_of_the_organization_country(): void
    {
        $this->assertSame('(19) 99876-5432', Phone::format('5519998765432', 'BR'));
        $this->assertSame('(19) 3234-5678', Phone::format('551932345678', 'BR'));
        $this->assertSame('55 1234 5678', Phone::format('525512345678', 'MX'));
        $this->assertSame('55 1234 5678', Phone::format('5215512345678', 'MX'));
        $this->assertSame('300 123 4567', Phone::format('573001234567', 'CO'));
        $this->assertSame('612 34 56 78', Phone::format('34612345678', 'ES'));
    }

    public function test_format_shows_the_dial_code_for_numbers_of_other_countries(): void
    {
        $this->assertSame('+34 612 34 56 78', Phone::format('34612345678', 'BR'));
        $this->assertSame('+55 (19) 99876-5432', Phone::format('5519998765432', 'ES'));
        $this->assertSame('+14155550123', Phone::format('14155550123', 'BR'));
    }

    public function test_links_use_the_full_number(): void
    {
        $this->assertSame('https://wa.me/34612345678', Phone::whatsAppLink('34612345678'));
        $this->assertSame('tel:+573001234567', Phone::callLink('573001234567'));
    }

    public function test_mask_example_and_dial_code_come_from_the_country(): void
    {
        $this->assertSame('999 99 99 99', Phone::mask('ES'));
        $this->assertSame('300 123 4567', Phone::example('CO'));
        $this->assertSame('+52', Phone::dialCode('MX'));
        $this->assertSame([11, 10], Phone::lengths('BR'));
    }

    public function test_without_country_uses_the_default_country(): void
    {
        $this->assertSame('(19) 99876-5432', Phone::format('5519998765432'));
        $this->assertSame('(19) 99876-5432', (new Contact(['wa_id' => '5519998765432']))->formattedPhone());
    }
}
