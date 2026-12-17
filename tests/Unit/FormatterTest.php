<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\Formatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FormatterTest extends TestCase
{
    use RefreshDatabase;

    public function test_money_uses_brazilian_format(): void
    {
        $this->assertSame('R$ 1.234,56', Formatter::money(1234.56));
        $this->assertSame('R$ 450,00', Formatter::money(450));
        $this->assertSame('R$ 0,00', Formatter::money(0));
        $this->assertSame('- R$ 80,00', Formatter::money(-80));
    }

    public function test_dates_use_brazilian_format(): void
    {
        $date = Carbon::create(2026, 12, 12, 8, 0);

        $this->assertSame('12/12/2026', Formatter::date($date));
        $this->assertSame('12/12/2026 às 08:00', Formatter::dateTime($date));
        $this->assertSame('12 de dezembro', Formatter::longDate($date));
        $this->assertSame('Sábado', Formatter::weekday($date));
    }

    public function test_relative_date_for_lists(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 10, 0));

        $this->assertSame('09:24', Formatter::relative(now()->setTime(9, 24)));
        $this->assertSame('Ontem', Formatter::relative(now()->subDay()));
        $this->assertSame('Seg', Formatter::relative(Carbon::create(2026, 12, 7, 11, 0)));
        $this->assertSame('01/12/2026', Formatter::relative(Carbon::create(2026, 12, 1)));
    }

    public function test_initials(): void
    {
        $this->assertSame('CS', Formatter::initials('Carlos Souza'));
        $this->assertSame('AF', Formatter::initials('Antônio da Silva Ferreira'));
        $this->assertSame('M', Formatter::initials('Maycon'));
    }

    public function test_money_input_and_parse_use_brazilian_format(): void
    {
        $this->assertSame('1.250,50', Formatter::moneyInput(1250.5));
        $this->assertSame('', Formatter::moneyInput(null));
        $this->assertSame(1250.5, Formatter::parseMoney('1.250,50'));
        $this->assertSame(450.0, Formatter::parseMoney('R$ 450'));
        $this->assertSame(80.0, Formatter::parseMoney('80,00'));
        $this->assertNull(Formatter::parseMoney('abc'));
        $this->assertNull(Formatter::parseMoney('12,345'));
    }

    public function test_money_uses_the_local_currency_of_each_country(): void
    {
        $this->assertSame('R$ 1.234,56', Formatter::money(1234.56, 'BR'));
        $this->assertSame('$1,234.56', Formatter::money(1234.56, 'MX'));
        $this->assertSame('$ 1.235', Formatter::money(1234.56, 'CO'));
        $this->assertSame('1.234,56 €', Formatter::money(1234.56, 'ES'));
        $this->assertSame('- 80,00 €', Formatter::money(-80, 'ES'));
    }

    public function test_currency_symbol_and_money_mask_follow_each_country(): void
    {
        $this->assertSame('R$', Formatter::currencySymbol('BR'));
        $this->assertSame('$', Formatter::currencySymbol('MX'));
        $this->assertSame('$', Formatter::currencySymbol('CO'));
        $this->assertSame('€', Formatter::currencySymbol('ES'));

        $this->assertSame("\$money(\$input, ',', '.', 2)", Formatter::moneyMask('BR'));
        $this->assertSame("\$money(\$input, '.', ',', 2)", Formatter::moneyMask('MX'));
        $this->assertSame("\$money(\$input, ',', '.', 0)", Formatter::moneyMask('CO'));
        $this->assertSame("\$money(\$input, ',', '.', 2)", Formatter::moneyMask('ES'));
    }

    public function test_money_follows_the_country_of_the_current_organization(): void
    {
        $user = User::factory()->create();
        $user->organization->update(['country' => 'ES']);
        $this->actingAs($user);

        $this->assertSame('450,00 €', Formatter::money(450));
        $this->assertSame('450,00', Formatter::moneyInput(450));
    }

    public function test_money_input_and_parse_use_the_separators_of_each_country(): void
    {
        $this->assertSame('1,250.50', Formatter::moneyInput(1250.5, 'MX'));
        $this->assertSame(1250.5, Formatter::parseMoney('1,250.50', 'MX'));
        $this->assertSame(1250.5, Formatter::parseMoney('$ 1250.50', 'MX'));
        $this->assertNull(Formatter::parseMoney('1.250,50', 'MX'));

        $this->assertSame('450.000', Formatter::moneyInput(450000, 'CO'));
        $this->assertSame(450000.0, Formatter::parseMoney('450.000', 'CO'));

        $this->assertSame('1.250,50', Formatter::moneyInput(1250.5, 'ES'));
        $this->assertSame(1250.5, Formatter::parseMoney('1.250,50 €', 'ES'));
    }

    public function test_dates_are_written_in_the_screen_language(): void
    {
        app()->setLocale('es');
        $date = Carbon::create(2026, 12, 12, 8, 0);

        $this->assertSame('12/12/2026', Formatter::date($date));
        $this->assertSame('12/12/2026 a las 08:00', Formatter::dateTime($date));
        $this->assertSame('12 de diciembre', Formatter::longDate($date));
        $this->assertSame('diciembre de 2026', Formatter::month($date));
        $this->assertSame('Sábado', Formatter::weekday($date));
        $this->assertSame('miércoles, 16/12 a las 10:00', Formatter::dayAndTime(Carbon::create(2026, 12, 16, 10, 0)));
    }

    public function test_relative_date_in_spanish(): void
    {
        app()->setLocale('es');
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 10, 0));

        $this->assertSame('Ayer', Formatter::relative(now()->subDay()));
        $this->assertSame('Lun', Formatter::relative(Carbon::create(2026, 12, 7, 11, 0)));
    }

    public function test_brazilian_month_and_short_day_names(): void
    {
        $this->assertSame('dezembro de 2026', Formatter::month(Carbon::create(2026, 12, 1)));
        $this->assertSame('quarta, 16/12 às 10:00', Formatter::dayAndTime(Carbon::create(2026, 12, 16, 10, 0)));
    }
}
