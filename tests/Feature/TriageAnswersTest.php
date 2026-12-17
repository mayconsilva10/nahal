<?php

namespace Tests\Feature;

use App\Enums\TriageStatus;
use App\Support\IdDocument;
use App\Support\Triage\TriageAnswers;
use App\Support\Triage\TriageCard;
use App\Support\Triage\TriageFields;
use Tests\TestCase;

class TriageAnswersTest extends TestCase
{
    public function test_cpf_is_checked_formatted_and_masked(): void
    {
        $this->assertTrue(IdDocument::isValidCpf('529.982.247-25'));
        $this->assertFalse(IdDocument::isValidCpf('529.982.247-26'));
        $this->assertFalse(IdDocument::isValidCpf('111.111.111-11'));
        $this->assertFalse(IdDocument::isValidCpf('1234'));

        $this->assertSame(['value' => '529.982.247-25', 'valid' => true], TriageAnswers::normalize(['type' => 'cpf'], '52998224725'));
        $this->assertSame(['value' => '123.456.789-00', 'valid' => false], TriageAnswers::normalize(['type' => 'cpf'], '123.456.789-00'));
        $this->assertSame('***.982.247-**', IdDocument::mask('529.982.247-25', 'BR'));
        $this->assertSame('CPF', IdDocument::label('BR'));
    }

    public function test_identity_document_follows_the_country(): void
    {
        $this->assertSame(['CURP', 'Cédula', 'DNI/NIE'], [IdDocument::label('MX'), IdDocument::label('CO'), IdDocument::label('ES')]);

        $this->assertSame(['value' => 'GODE561231HDFRRN09', 'valid' => true], TriageAnswers::normalize(['type' => 'cpf'], 'gode561231hdfrrn09', 'MX'));
        $this->assertFalse(TriageAnswers::normalize(['type' => 'cpf'], '52998224725', 'MX')['valid']);

        $this->assertSame(['value' => '1.020.304.050', 'valid' => true], TriageAnswers::normalize(['type' => 'cpf'], '1020304050', 'CO'));
        $this->assertFalse(TriageAnswers::normalize(['type' => 'cpf'], '123', 'CO')['valid']);

        $this->assertSame(['value' => '12345678Z', 'valid' => true], TriageAnswers::normalize(['type' => 'cpf'], '12.345.678-z', 'ES'));
        $this->assertSame(['value' => 'X1234567L', 'valid' => true], TriageAnswers::normalize(['type' => 'cpf'], 'X1234567L', 'ES'));
        $this->assertFalse(TriageAnswers::normalize(['type' => 'cpf'], '12345678A', 'ES')['valid']);

        $this->assertSame('*****678Z', IdDocument::mask('12345678Z', 'ES'));
        $this->assertSame('******4050', IdDocument::mask('1.020.304.050', 'CO'));
    }

    public function test_dates_yes_no_and_options_are_standardized(): void
    {
        $this->assertSame('05/03/2026', TriageAnswers::normalize(['type' => 'data'], '5/3/2026')['value']);
        $this->assertSame('05/03/2026', TriageAnswers::normalize(['type' => 'data'], '2026-03-05')['value']);
        $this->assertSame('31/02/2026', TriageAnswers::normalize(['type' => 'data'], '31/02/2026')['value'], 'Data impossível fica como o cliente disse.');
        $this->assertSame('março de 2025', TriageAnswers::normalize(['type' => 'data'], 'março de 2025')['value']);

        $this->assertSame('Sim', TriageAnswers::normalize(['type' => 'sim_nao'], 'sim')['value']);
        $this->assertSame('Não', TriageAnswers::normalize(['type' => 'sim_nao'], 'nao')['value']);

        $this->assertSame('Apartamento', TriageAnswers::normalize(['type' => 'opcoes', 'options' => ['Casa', 'Apartamento']], 'apartamento')['value']);

        $this->assertNull(TriageAnswers::normalize(['type' => 'texto'], '   '));
        $this->assertNull(TriageAnswers::normalize(['type' => 'foto'], 'mandei a foto'), 'Foto só é marcada quando a foto chega.');
    }

    public function test_fields_get_unique_keys_and_choice_without_options_becomes_text(): void
    {
        $fields = TriageFields::clean([
            ['label' => 'Nome completo', 'type' => 'texto'],
            ['label' => 'Nome completo', 'type' => 'texto', 'required' => false],
            ['label' => 'Tipo', 'type' => 'opcoes', 'options' => ''],
            ['label' => '   '],
            ['label' => 'Tipo de imóvel', 'type' => 'opcoes', 'options' => 'Casa, Apartamento, Casa'],
        ]);

        $this->assertSame(['nome_completo', 'nome_completo_2', 'tipo', 'tipo_de_imovel'], array_column($fields, 'key'));
        $this->assertFalse($fields[1]['required']);
        $this->assertSame('texto', $fields[2]['type']);
        $this->assertSame(['Casa', 'Apartamento'], $fields[3]['options']);
    }

    public function test_ready_only_when_every_required_answer_is_valid(): void
    {
        $fields = TriageFields::clean([
            ['label' => 'Nome', 'type' => 'texto'],
            ['label' => 'CPF', 'type' => 'cpf'],
            ['label' => 'Foto', 'type' => 'foto', 'required' => false],
        ]);
        $name = ['nome' => ['value' => 'Ana', 'valid' => true]];

        $this->assertSame(TriageStatus::Collecting, TriageCard::statusFor($fields, $name, 'pronto'));
        $this->assertSame(TriageStatus::Collecting, TriageCard::statusFor($fields, $name + ['cpf' => ['value' => '123', 'valid' => false]], 'pronto'));
        $this->assertSame(TriageStatus::Ready, TriageCard::statusFor($fields, $name + ['cpf' => ['value' => '529.982.247-25', 'valid' => true]], 'coletando'));
        $this->assertSame(TriageStatus::OutOfScope, TriageCard::statusFor($fields, $name, 'fora'));
    }

    public function test_decline_message_uses_the_first_name_only_when_it_is_a_name(): void
    {
        $this->assertStringStartsWith('Olá, Ana!', TriageCard::declineMessage('Ana Paula Ferreira'));
        $this->assertStringStartsWith('Olá! Obrigado', TriageCard::declineMessage('+5519999998888'));
        $this->assertStringNotContainsString('direito', TriageCard::declineMessage('Ana'));
    }
}
