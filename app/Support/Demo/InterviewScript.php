<?php

namespace App\Support\Demo;

use App\Support\Formatter;
use App\Support\Localization;
use Illuminate\Support\Str;

/**
 * Roteiro simulado da entrevista por voz (§8): perguntas, falas de exemplo e interpretação das respostas.
 *
 * Não há IA nesta fase. A "transcrição" devolve uma fala de exemplo e a interpretação usa regras simples
 * por palavras-chave. Quando a Claude API entrar, esta classe é substituída pelo processamento real.
 */
class InterviewScript
{
    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_PENDING = 'pending';

    /**
     * Última pergunta: o complemento de como o assistente deve trabalhar.
     */
    public const ONBOARDING = 'onboarding';

    /**
     * Quantas perguntas sobre o ramo a entrevista faz antes do complemento.
     */
    public const BUSINESS_QUESTION_COUNT = 10;

    /**
     * Assuntos que toda entrevista pergunta, em qualquer ramo (o assistente precisa deles para atender).
     */
    public const REQUIRED_TOPICS = ['services', 'pricing', 'hours', 'payment'];

    /**
     * Expressões que indicam dúvida: a informação fica pendente em vez de ser inventada.
     */
    private const UNSURE_TERMS = [
        'não sei', 'nao sei', 'preciso pensar', 'não tenho certeza', 'nao tenho certeza', 'ainda não decidi', 'ainda nao decidi', 'depois eu vejo', 'pergunta depois',
        'no sé', 'no se', 'tengo que pensar', 'no estoy seguro', 'no estoy segura', 'todavía no decido', 'todavia no decido', 'después veo', 'despues veo', 'pregúntame después',
    ];

    /**
     * Expressões que indicam preço dependente de avaliação.
     */
    private const EVALUATION_TERMS = ['depende', 'avaliar', 'avaliação', 'avaliacao', 'visita', 'ver o local', 'olhar antes', 'evaluar', 'evaluación', 'evaluacion', 'ver el lugar', 'revisar antes'];

    private const EMERGENCY_TERMS = ['emergência', 'emergencia', 'plantão', 'plantao', '24 horas', '24h', 'urgencia', 'guardia'];

    public function __construct(private BusinessRepository $business) {}

    /**
     * Mensagem de abertura (§8.2).
     */
    public function opening(): string
    {
        return __('Vou conhecer um pouco sobre seu negócio para aprender como você trabalha e ajudar a atender seus clientes.', [], $this->locale());
    }

    /**
     * Todas as perguntas da entrevista, na ordem: as 10 sobre o ramo (as geradas pela IA para o negócio ou, sem elas,
     * as padrão) e, por último, o complemento de como o assistente deve trabalhar.
     *
     * @return array<string, array{topic: string, section: string, label: string, question: string, hint: string, sample: string, sample_summary: string, reply: string}>
     */
    public function questions(): array
    {
        return [...$this->businessQuestions(), self::ONBOARDING => $this->onboardingQuestion()];
    }

    /**
     * As 10 perguntas sobre o ramo: as guardadas para o negócio (adaptadas pela IA) ou as padrão.
     *
     * @return array<string, array{topic: string, section: string, label: string, question: string, hint: string, sample: string, sample_summary: string, reply: string}>
     */
    public function businessQuestions(): array
    {
        $defaults = $this->defaultQuestions();
        $questions = [];

        foreach ($this->storedQuestions() as $id => $stored) {
            if (! is_string($id) || $id === self::ONBOARDING || ! is_array($stored) || trim((string) ($stored['question'] ?? '')) === '') {
                continue;
            }

            $base = $defaults[$id] ?? null;

            if ($base === null) {
                if (trim((string) ($stored['label'] ?? '')) === '' || ! array_key_exists($stored['section'] ?? '', $this->sections())) {
                    continue;
                }

                $base = [
                    'topic' => '',
                    'section' => $stored['section'],
                    'label' => trim($stored['label']),
                    'question' => '',
                    'hint' => '',
                    'sample' => __('Ainda não sei, preciso pensar.', [], $this->locale()),
                    'sample_summary' => '',
                    'reply' => __('Anotado. Vou usar isso ao atender seus clientes.', [], $this->locale()),
                ];
            }

            $title = trim((string) ($stored['title'] ?? ''));
            $hint = trim((string) ($stored['hint'] ?? ''));

            $questions[$id] = [
                ...$base,
                'topic' => $title !== '' ? $title : ($base['topic'] !== '' ? $base['topic'] : $base['label']),
                'question' => trim($stored['question']),
                'hint' => $hint !== '' ? $hint : $base['hint'],
            ];
        }

        return $questions !== [] ? $questions : $defaults;
    }

    /**
     * Última pergunta: o assistente é como um funcionário novo que precisa aprender as regras da empresa.
     *
     * @return array{topic: string, section: string, label: string, question: string, hint: string, sample: string, sample_summary: string, reply: string}
     */
    public function onboardingQuestion(): array
    {
        return [
            'topic' => __('Regras da casa', [], $this->locale()),
            'section' => 'service',
            'label' => __('Como o assistente deve trabalhar', [], $this->locale()),
            'question' => __('Agora imagine que o assistente é um funcionário novo. O que ele precisa saber para atender do seu jeito?', [], $this->locale()),
            'hint' => __('Ex.: como falar com o cliente, o que nunca pode fazer sem falar com você e as regras da sua empresa.', [], $this->locale()),
            'sample' => __('Fale de um jeito simples e educado. Nunca dê desconto, feche preço ou marque horário sem falar comigo.', [], $this->locale()),
            'sample_summary' => __('Fala de um jeito simples e educado. Não dá desconto, não fecha preço e não marca horário sem confirmar com o responsável.', [], $this->locale()),
            'reply' => __('Combinado. Vou seguir essas regras como um funcionário da casa.', [], $this->locale()),
        ];
    }

    /**
     * Tamanho máximo do resumo de cada item: o complemento junta várias regras e precisa de mais espaço.
     */
    public function summaryLimit(string $questionId): int
    {
        return $questionId === self::ONBOARDING ? 500 : 180;
    }

    /**
     * Perguntas guardadas para o negócio (geradas pela IA), na ordem.
     *
     * @return array<mixed>
     */
    private function storedQuestions(): array
    {
        return app(InterviewRepository::class)->adaptedQuestions()['questions'];
    }

    /**
     * As 10 perguntas padrão sobre o trabalho, usadas sem IA (ou como base para a IA adaptar).
     *
     * @return array<string, array{topic: string, section: string, label: string, question: string, hint: string, sample: string, sample_summary: string, reply: string}>
     */
    public function defaultQuestions(): array
    {
        $profile = $this->business->profile();
        $isAirConditioning = $this->isAirConditioning($profile['activity']);
        $activity = mb_strtolower($profile['activity']);
        $city = Str::before($profile['city'], ' - ');

        return [
            'services' => [
                'topic' => __('Serviços', [], $this->locale()),
                'section' => 'work',
                'label' => __('Serviços oferecidos', [], $this->locale()),
                'question' => __('Qual serviço você faz?', [], $this->locale()),
                'hint' => __('Fale do seu jeito. Ex.: “Faço instalação e manutenção.”', [], $this->locale()),
                'sample' => $isAirConditioning
                    ? __('Sou técnico de ar-condicionado e faço instalação, limpeza e manutenção preventiva de aparelhos split.', [], $this->locale())
                    : __('Trabalho como :activity e atendo casas e pequenos comércios.', ['activity' => $activity], $this->locale()),
                'sample_summary' => $isAirConditioning
                    ? __('Instalação, limpeza e manutenção preventiva de ar-condicionado split.', [], $this->locale())
                    : __(':Activity para casas e pequenos comércios.', ['activity' => $activity], $this->locale()),
                'reply' => __('Ótimo! Vou usar isso para responder quando perguntarem o que você faz.', [], $this->locale()),
            ],
            'restrictions' => [
                'topic' => __('O que você não faz', [], $this->locale()),
                'section' => 'work',
                'label' => __('Serviços que não faz', [], $this->locale()),
                'question' => __('Tem algum serviço que você não faz?', [], $this->locale()),
                'hint' => __('Assim o assistente não promete o que você não oferece.', [], $this->locale()),
                'sample' => $isAirConditioning
                    ? __('Não faço instalação acima do segundo andar e não mexo com ar-condicionado de carro.', [], $this->locale())
                    : __('Não faço serviço em prédio comercial grande, só em casa e loja pequena.', [], $this->locale()),
                'sample_summary' => $isAirConditioning
                    ? __('Não faz instalação acima do 2º andar nem ar-condicionado automotivo.', [], $this->locale())
                    : __('Não atende prédios comerciais grandes.', [], $this->locale()),
                'reply' => __('Anotado. Quando pedirem isso, o assistente avisa com educação que você não faz.', [], $this->locale()),
            ],
            'products' => [
                'topic' => __('Produtos', [], $this->locale()),
                'section' => 'work',
                'label' => __('Produtos', [], $this->locale()),
                'question' => $isAirConditioning
                    ? __('Você também vende peças ou produtos?', [], $this->locale())
                    : __('Além do seu serviço, você vende algum produto?', [], $this->locale()),
                'hint' => $isAirConditioning
                    ? __('Ex.: suportes, peças, materiais.', [], $this->locale())
                    : __('Se não vende nada, é só dizer “não vendo”.', [], $this->locale()),
                'sample' => $isAirConditioning
                    ? __('Vendo suporte metálico, por 80 reais, e o kit de tubulação para instalação.', [], $this->locale())
                    : __('Vendo alguns materiais quando o cliente não tem.', [], $this->locale()),
                'sample_summary' => $isAirConditioning
                    ? __('Suporte metálico (:price) e kit de tubulação para instalação.', ['price' => Formatter::money(80)], $this->locale())
                    : __('Materiais, quando o cliente não tem.', [], $this->locale()),
                'reply' => __('Certo. Esses produtos podem entrar nos seus orçamentos.', [], $this->locale()),
            ],
            'pricing' => [
                'topic' => __('Preços', [], $this->locale()),
                'section' => 'commercial',
                'label' => __('Preços e orçamentos', [], $this->locale()),
                'question' => $isAirConditioning
                    ? __('Na instalação, você cobra um valor fixo ou precisa avaliar o local antes?', [], $this->locale())
                    : __('Você cobra um valor fixo ou precisa avaliar antes de passar o orçamento?', [], $this->locale()),
                'hint' => __('Pode dizer um valor de referência, se tiver.', [], $this->locale()),
                'sample' => $isAirConditioning
                    ? __('Depende do local. A instalação simples sai a partir de 450 reais.', [], $this->locale())
                    : __('Depende do serviço. Preciso ver o local antes de passar o preço.', [], $this->locale()),
                'sample_summary' => $isAirConditioning
                    ? __('Instalação a partir de :price; o valor final depende da avaliação do local.', ['price' => Formatter::money(450)], $this->locale())
                    : __('O preço depende da avaliação do local.', [], $this->locale()),
                'reply' => __('Entendi. O assistente pode informar esse valor como referência, e o preço final é sempre confirmado por você.', [], $this->locale()),
            ],
            'timeline' => [
                'topic' => __('Prazo', [], $this->locale()),
                'section' => 'work',
                'label' => __('Prazo e agendamento', [], $this->locale()),
                'question' => __('Quanto tempo leva o serviço? E com quanto tempo de antecedência o cliente precisa marcar?', [], $this->locale()),
                'hint' => __('Ex.: “Uma instalação leva umas 3 horas. Marco com 2 dias de antecedência.”', [], $this->locale()),
                'sample' => __('Uma instalação leva umas 3 horas. Normalmente marco com 2 dias de antecedência.', [], $this->locale()),
                'sample_summary' => __('Instalação leva cerca de 3 horas; agenda com 2 dias de antecedência.', [], $this->locale()),
                'reply' => __('Anotado. Vou usar isso para combinar prazos e datas com os clientes.', [], $this->locale()),
            ],
            'region' => [
                'topic' => __('Região', [], $this->locale()),
                'section' => 'work',
                'label' => __('Região e deslocamento', [], $this->locale()),
                'question' => trim($profile['region']) !== ''
                    ? __('Você atende em :region. Cobra alguma taxa de deslocamento?', ['region' => $profile['region']], $this->locale())
                    : __('Em quais cidades ou bairros você atende? Cobra alguma taxa de deslocamento?', [], $this->locale()),
                'hint' => __('Se não cobra, é só dizer.', [], $this->locale()),
                'sample' => __('Em :city não cobro. Para as cidades vizinhas cobro 30 reais de deslocamento.', ['city' => $city], $this->locale()),
                'sample_summary' => __('Atende :region. Sem taxa em :city; :price de deslocamento nas cidades vizinhas.', ['region' => $profile['region'], 'city' => $city, 'price' => Formatter::money(30)], $this->locale()),
                'reply' => __('Anotado. Vou considerar essa regra de deslocamento nos próximos atendimentos.', [], $this->locale()),
            ],
            'hours' => [
                'topic' => __('Horários', [], $this->locale()),
                'section' => 'work',
                'label' => __('Horários de trabalho', [], $this->locale()),
                'question' => __('Quais dias e horários você trabalha?', [], $this->locale()),
                'hint' => __('Ex.: “Segunda a sexta, das 8h às 18h.”', [], $this->locale()),
                'sample' => __('De segunda a sexta, das 8h às 18h. No sábado, até o meio-dia.', [], $this->locale()),
                'sample_summary' => __('Segunda a sexta, das 8h às 18h; sábado, das 8h às 12h.', [], $this->locale()),
                'reply' => __('Combinado. O assistente só vai sugerir horários dentro desse período.', [], $this->locale()),
            ],
            'emergency' => [
                'topic' => __('Emergências', [], $this->locale()),
                'section' => 'work',
                'label' => __('Atendimento de emergência', [], $this->locale()),
                'question' => __('E emergência fora desse horário, você atende?', [], $this->locale()),
                'hint' => __('Se ainda não decidiu, pode dizer. Fica para depois.', [], $this->locale()),
                'sample' => __('Ainda não sei, preciso pensar.', [], $this->locale()),
                'sample_summary' => '',
                'reply' => __('Certo. O assistente vai seguir essa orientação quando pedirem atendimento urgente.', [], $this->locale()),
            ],
            'payment' => [
                'topic' => __('Pagamento', [], $this->locale()),
                'section' => 'commercial',
                'label' => __('Formas de pagamento', [], $this->locale()),
                'question' => __('Quais formas de pagamento você aceita?', [], $this->locale()),
                'hint' => __('Pix, dinheiro, cartão, parcelamento...', [], $this->locale()),
                'sample' => __('Pix, dinheiro e cartão. No cartão parcelo em até 3 vezes.', [], $this->locale()),
                'sample_summary' => __('Pix, dinheiro e cartão (até 3x no cartão).', [], $this->locale()),
                'reply' => __('Anotado. Vou informar essas opções quando perguntarem.', [], $this->locale()),
            ],
            'warranty' => [
                'topic' => __('Garantia', [], $this->locale()),
                'section' => 'commercial',
                'label' => __('Garantias e cancelamento', [], $this->locale()),
                'question' => __('Você dá garantia? E se o cliente cancelar em cima da hora?', [], $this->locale()),
                'hint' => __('Ex.: prazo da garantia e regra de cancelamento.', [], $this->locale()),
                'sample' => __('Dou 90 dias de garantia na instalação. Se cancelar com menos de 24 horas, cobro a visita.', [], $this->locale()),
                'sample_summary' => __('Garantia de 90 dias na instalação. Cancelamento com menos de 24 h: cobra a visita.', [], $this->locale()),
                'reply' => __('Entendi. Mudanças nessas regras sempre vão passar por você.', [], $this->locale()),
            ],
        ];
    }

    /**
     * Como cada assunto aparece na tela "Ensine seu assistente": ícone, nome curto, uma pergunta típica de cliente
     * e a resposta de exemplo da demonstração (usada quando o resumo é o da fala de exemplo e não há IA).
     *
     * @return array<string, array{icon: string, title: string, client_question: string, sample_reply: string}>
     */
    public function presentation(): array
    {
        $defaults = $this->defaultPresentation();
        $storedQuestions = $this->storedQuestions();
        $presentation = [];

        foreach ($this->questions() as $id => $question) {
            $stored = is_array($storedQuestions[$id] ?? null) ? $storedQuestions[$id] : [];
            $default = $defaults[$id] ?? ['icon' => 'sparkles', 'title' => $question['topic'], 'client_question' => '', 'sample_reply' => ''];
            $title = trim((string) ($stored['title'] ?? ''));
            $clientQuestion = trim((string) ($stored['client_question'] ?? ''));

            $presentation[$id] = [
                ...$default,
                'title' => $title !== '' ? $title : $default['title'],
                'client_question' => $clientQuestion !== '' ? $clientQuestion : $default['client_question'],
            ];
        }

        return $presentation;
    }

    /**
     * @return array<string, array{icon: string, title: string, client_question: string, sample_reply: string}>
     */
    private function defaultPresentation(): array
    {
        $profile = $this->business->profile();
        $isAirConditioning = $this->isAirConditioning($profile['activity']);
        $city = Str::before($profile['city'], ' - ');

        return [
            'services' => [
                'icon' => 'wrench',
                'title' => __('O que eu faço', [], $this->locale()),
                'client_question' => __('Oi! Que tipo de serviço vocês fazem?', [], $this->locale()),
                'sample_reply' => $isAirConditioning
                    ? __('Oi! Faço instalação, limpeza e manutenção preventiva de ar-condicionado split. Do que você precisa?', [], $this->locale())
                    : __('Oi! Atendo casas e pequenos comércios. Do que você precisa?', [], $this->locale()),
            ],
            'restrictions' => [
                'icon' => 'no-symbol',
                'title' => __('O que eu não faço', [], $this->locale()),
                'client_question' => $isAirConditioning ? __('Vocês consertam ar-condicionado de carro?', [], $this->locale()) : __('Vocês atendem em prédio comercial grande?', [], $this->locale()),
                'sample_reply' => $isAirConditioning
                    ? __('Esse serviço eu não faço, me desculpe. Trabalho com ar-condicionado split em casas e comércios.', [], $this->locale())
                    : __('Esse tipo de serviço eu não faço, me desculpe. Atendo casas e lojas pequenas.', [], $this->locale()),
            ],
            'products' => [
                'icon' => 'tag',
                'title' => __('O que eu vendo', [], $this->locale()),
                'client_question' => __('Vocês vendem peças também?', [], $this->locale()),
                'sample_reply' => $isAirConditioning
                    ? __('Vendo sim! Tenho suporte metálico por :price e kit de tubulação para instalação.', ['price' => Formatter::money(80)], $this->locale())
                    : __('Vendo alguns materiais, quando você não tiver. Do que você precisa?', [], $this->locale()),
            ],
            'pricing' => [
                'icon' => 'banknotes',
                'title' => __('Preço', [], $this->locale()),
                'client_question' => __('Quanto custa?', [], $this->locale()),
                'sample_reply' => $isAirConditioning
                    ? __('A instalação simples sai a partir de :price. O valor certinho depende do local, preciso avaliar antes.', ['price' => Formatter::money(450)], $this->locale())
                    : __('O preço depende do serviço. Preciso ver o local antes de passar o valor.', [], $this->locale()),
            ],
            'region' => [
                'icon' => 'map-pin',
                'title' => __('Onde eu atendo', [], $this->locale()),
                'client_question' => __('Vocês atendem no meu bairro?', [], $this->locale()),
                'sample_reply' => __('Atendo :region. Em :city não cobro deslocamento; nas cidades vizinhas a taxa é :price.', ['region' => $profile['region'], 'city' => $city, 'price' => Formatter::money(30)], $this->locale()),
            ],
            'hours' => [
                'icon' => 'clock',
                'title' => __('Horário', [], $this->locale()),
                'client_question' => __('Que dia e horário vocês trabalham?', [], $this->locale()),
                'sample_reply' => __('Trabalho de segunda a sexta, das 8h às 18h, e no sábado até o meio-dia.', [], $this->locale()),
            ],
            'emergency' => [
                'icon' => 'bolt',
                'title' => __('Urgência', [], $this->locale()),
                'client_question' => __('É urgente! Dá para vir hoje à noite?', [], $this->locale()),
                'sample_reply' => __('Vou confirmar com o responsável e já te dou um retorno, tudo bem?', [], $this->locale()),
            ],
            'payment' => [
                'icon' => 'credit-card',
                'title' => __('Pagamento', [], $this->locale()),
                'client_question' => __('Aceita cartão?', [], $this->locale()),
                'sample_reply' => __('Aceito Pix, dinheiro e cartão. No cartão, parcelo em até 3 vezes.', [], $this->locale()),
            ],
            'warranty' => [
                'icon' => 'shield-check',
                'title' => __('Garantia', [], $this->locale()),
                'client_question' => __('O serviço tem garantia?', [], $this->locale()),
                'sample_reply' => __('Tem sim! A instalação tem 90 dias de garantia. Só lembrando: se cancelar com menos de 24 horas, a visita é cobrada.', [], $this->locale()),
            ],
            'timeline' => [
                'icon' => 'calendar',
                'title' => __('Prazo', [], $this->locale()),
                'client_question' => __('Quanto tempo demora? Dá para marcar para amanhã?', [], $this->locale()),
                'sample_reply' => __('A instalação leva umas 3 horas. Costumo marcar com 2 dias de antecedência.', [], $this->locale()),
            ],
            self::ONBOARDING => [
                'icon' => 'briefcase',
                'title' => __('Regras da casa', [], $this->locale()),
                'client_question' => __('Faz um desconto pra mim?', [], $this->locale()),
                'sample_reply' => __('Vou ver isso com o responsável e já te retorno, combinado?', [], $this->locale()),
            ],
        ];
    }

    /**
     * Títulos das seções do perfil, na ordem em que aparecem no resumo.
     *
     * @return array<string, string>
     */
    public function sections(): array
    {
        return [
            'work' => __('Sobre o seu trabalho', [], $this->locale()),
            'commercial' => __('Regras comerciais', [], $this->locale()),
            'service' => __('Como atender', [], $this->locale()),
        ];
    }

    /**
     * Perguntas que fazem sentido diante das respostas já dadas (entrevista adaptativa).
     *
     * @param  array<string, array<string, mixed>>  $answers
     * @return list<string>
     */
    public function plannedQuestions(array $answers): array
    {
        return array_values(array_filter(
            array_keys($this->questions()),
            fn (string $id): bool => $this->shouldAsk($id, $answers),
        ));
    }

    /**
     * Se a pergunta deve ser feita. A de emergência é dispensada quando o horário já falou disso.
     *
     * @param  array<string, array<string, mixed>>  $answers
     */
    public function shouldAsk(string $questionId, array $answers): bool
    {
        if ($questionId === 'emergency' && isset($answers['hours'])) {
            return ! $this->mentions($answers['hours']['answer'], self::EMERGENCY_TERMS);
        }

        return true;
    }

    /**
     * Transcrição simulada da fala para a pergunta.
     */
    public function transcriptionFor(string $questionId): string
    {
        return $this->questions()[$questionId]['sample'] ?? '';
    }

    /**
     * Interpreta a resposta: o que foi entendido, a situação e a fala do assistente.
     *
     * @return array{summary: string, status: string, reply: string}
     */
    public function interpret(string $questionId, string $answer): array
    {
        $question = $this->questions()[$questionId] ?? $this->onboardingQuestion();
        $answer = trim($answer);

        if ($this->mentions($answer, self::UNSURE_TERMS)) {
            return [
                'summary' => '',
                'status' => self::STATUS_PENDING,
                'reply' => __('Sem problema. Deixo isso como pendente e pergunto de novo mais tarde. O assistente não vai inventar uma resposta.', [], $this->locale()),
            ];
        }

        $summary = $answer === $question['sample'] && $question['sample_summary'] !== ''
            ? $question['sample_summary']
            : Str::ucfirst(Str::limit($answer, $this->summaryLimit($questionId)));

        $reply = $question['reply'];

        if ($questionId === 'pricing' && $this->mentions($answer, self::EVALUATION_TERMS)) {
            $reply = __('Entendi. Então vou configurar a IA para não informar um preço definitivo sem conhecer as condições do serviço.', [], $this->locale());
        }

        return [
            'summary' => $summary,
            'status' => self::STATUS_CONFIRMED,
            'reply' => $reply,
        ];
    }

    /**
     * Resposta registrada quando o prestador pula a pergunta.
     *
     * @return array{summary: string, status: string, reply: string}
     */
    public function skipped(): array
    {
        return [
            'summary' => '',
            'status' => self::STATUS_PENDING,
            'reply' => __('Tudo bem. Deixo essa pergunta como pendente para você responder quando quiser.', [], $this->locale()),
        ];
    }

    /**
     * Idioma das perguntas e falas: o do assistente da organização.
     */
    private function locale(): string
    {
        return Localization::assistantLocale();
    }

    /**
     * Ramo de ar-condicionado, em português ou espanhol: ganha exemplos próprios.
     */
    private function isAirConditioning(string $activity): bool
    {
        return Str::contains(mb_strtolower($activity), ['ar-condicionado', 'ar condicionado', 'aire acondicionado']);
    }

    /**
     * @param  list<string>  $terms
     */
    private function mentions(string $text, array $terms): bool
    {
        return Str::contains(mb_strtolower($text), $terms);
    }
}
