# ServiceFlow — Progresso: Financeiro e Relatórios

> Fonte de verdade para retomar o trabalho em qualquer sessão. Plano em `.claude/serviceflow/gestao/PLANO.md`.
> Atualize ao concluir cada etapa e sempre que encerrar uma sessão no meio de uma etapa.

## Status das etapas

| Etapa | Nome | Status | Concluída em |
|---|---|---|---|
| 1 | Recebimentos das ordens de serviço | concluída | 2026-12-14 |
| 2 | Gastos | concluída | 2026-12-14 |
| 3 | Tela Financeiro | concluída | 2026-12-14 |
| 4 | Tela Relatórios | concluída | 2026-12-14 |
| 5 | Ligações e polimento | concluída | 2026-12-14 |

Status possíveis: `pendente`, `em andamento`, `concluída`, `bloqueada`.

## Próxima etapa

Nenhuma: plano de Financeiro e Relatórios concluído.

## Em andamento (preencher se a sessão for interrompida no meio de uma etapa)

- Etapa:
- Já feito:
- Falta fazer:
- Último estado das validações:

## Decisões

- 2026-12-14: Equipe removida da tela "Mais" e fora deste plano; só Financeiro e Relatórios.
- Versões simples (§12.3 deixa "financeiro completo" e "relatórios complexos" fora do MVP).

## Registro das etapas

(cada etapa concluída acrescenta aqui: arquivos principais, migrations, testes, decisões e pendências)

### Etapa 1 — Recebimentos das ordens de serviço (2026-12-14)

- Migration `2026_12_14_093746_create_payments_table` (organization_id, service_order_id/contact_id nullable, client_name,
  amount decimal, method string, paid_at date, notes). Model `Payment` (+ `PaymentFactory` com estado `forServiceOrder`),
  enum `App\Enums\PaymentMethod` (valores em português: Pix, Dinheiro, Cartão, Transferência, Outro; `options()`).
  Relações `payments()` em `Organization` e `ServiceOrder`.
- `app/Support/Demo/PaymentRepository.php` (register, remove, forServiceOrder, totalPaid, remaining, situation; constantes
  PAID/PARTIALLY_PAID/UNPAID) e `app/Support/Live/LivePaymentRepository.php` (só aceita OS da própria organização:
  `findOrFail` → ModelNotFoundException). Ligação em `AppServiceProvider` via `bindLiveRepository`.
- Registro em array: id, service_order_id, client_id, client_name, amount, method (string), paid_at (Carbon, início do dia), notes.
- Demo: OS 4 e 5 pagas (5 em duas vezes), OS 7 paga em parte (150 de 300), OS 6 sem pagamento.
- Tela `pages/service-orders/show`: card "Pagamento" (primeiro da coluna de detalhes) com selo Pago/Pago em parte/Falta receber,
  "Já recebi" e "Falta receber", botão "Registrar pagamento" (some quando pago) abrindo formulário inline
  (valor preenchido com o que falta, forma = Pix, data = hoje), lista com "Desfazer" (wire:confirm). Oculto em OS cancelada.
  Valor acima do que falta pede marcar "O cliente pagou esse valor mesmo". Campo notes existe no modelo mas não aparece na tela.
- Testes: `tests/Feature/PaymentsTest.php` (7) e `tests/Feature/LivePaymentsTest.php` (3). Suíte: 440 passando.
- Verificação visual: 1440 px ok (Chrome, servidor com WHATSAPP_LIVE_MODE=false). 390 px pendente: a janela do Chrome não redimensionou.
- Obs.: o `.env` local roda com modo real ligado e a organização real não tem OS; para ver a demonstração use `WHATSAPP_LIVE_MODE=false`.

### Etapa 2 — Gastos (2026-12-14)

- Migration `2026_12_14_094450_create_expenses_table` (organization_id, service_order_id nullable/nullOnDelete, description,
  amount decimal, category string, spent_at date; índice organization_id+spent_at) — já aplicada no banco local.
  Model `Expense` (+ `ExpenseFactory` com estado `forServiceOrder`), enum `App\Enums\ExpenseCategory`
  (Material, Combustível, Ferramenta, Alimentação, Outro; `options()` e `icon()`). Relações `expenses()` em `Organization` e `ServiceOrder`.
  Ícones novos `truck` e `shopping-bag` em `app/Support/Icons.php`.
- `app/Support/Demo/ExpenseRepository.php` (create, update, remove, inMonth(mês), totalInMonth(mês)) e
  `app/Support/Live/LiveExpenseRepository.php` (só liga a OS da própria organização: `findOrFail`). Ligação no `AppServiceProvider`.
- Registro em array: id, description, amount, category (string), spent_at (Carbon, início do dia), service_order_id.
- Demo: 3 gastos no mês atual (1 ligado à OS 1; total R$ 317,50) e 1 no mês passado (R$ 480,00).
- Tela `pages/finance/expense-form` (rotas `financeiro.gastos.create` `/financeiro/gastos/novo` e `financeiro.gastos.edit`
  `/financeiro/gastos/{expense}/editar`): "O que foi?", "Quanto?", "Quando?" (hoje), tipo em botões grandes (radio),
  "Foi para algum serviço?" (select opcional, OS não canceladas). Aceita `?os=` para já ligar a uma OS. Na edição, "Excluir este gasto"
  (wire:confirm). Depois de salvar/excluir grava `session('finance_notice')` e volta para `financeiro.index` se existir;
  senão para `mais` (fallback até a Etapa 3 criar a rota). **Etapa 3: exibir `finance_notice` na tela Financeiro.**
- Testes: `tests/Feature/ExpensesTest.php` (8) e `tests/Feature/LiveExpensesTest.php` (3). Suíte: 451 passando.
- Verificação visual: 1440 px ok (Chrome, servidor em 127.0.0.1:8000). 390 px pendente: a janela do Chrome não redimensionou.

### Etapa 3 — Tela Financeiro (2026-12-14)

- Sem migrations. Tela `resources/views/pages/finance/index.blade.php`, rota `financeiro.index` (`/financeiro`).
  Query string: `?mes=aaaa-mm` (vazio = mês atual; inválido ou futuro volta ao atual) e `?aba=gastos` (padrão entradas).
  Seletor de mês (setas; "próximo" some no mês atual), 3 números Entrou/Gastei/Sobrou (vira "Faltou" em vermelho se negativo),
  bloco "Falta receber" (todas as OS concluídas com saldo, de qualquer mês, mais antigas primeiro, "Feito há N dias",
  link para a OS, total no topo; vazio = "Ninguém está devendo"), abas Entradas/Gastos com contagem, estados vazios,
  botão "Anotar gasto" no cabeçalho. Mostra `session('finance_notice')`.
- `PaymentRepository`: `inMonth`, `totalInMonth`, `paidByServiceOrder` (id OS => pago) e `outstanding(Collection $completedOrders)`
  (itens `order`, `remaining`, `days`). `LivePaymentRepository` sobrescreve `inMonth` e `paidByServiceOrder` (SUM agrupado).
  `Formatter::month()` ("dezembro de 2026"; a tela usa `first-letter:uppercase`). Estado `completed()` em `ServiceOrderFactory`.
- "Mais": Financeiro saiu de "Em breve" e virou grupo "Seu dinheiro"; Relatórios segue em "Em breve". Sidebar: item
  `financeiro` (ícone banknotes) após "Ordens de serviço" em `app/Support/Navigation.php`. `expense-form` volta sempre a `financeiro.index`.
- Testes: `tests/Feature/FinanceTest.php` (9) e `tests/Feature/LiveFinanceTest.php` (2); `MoreTest` ajustado. Suíte: 462 passando.
- Verificação visual: 1440 px ok (Chrome, `WHATSAPP_LIVE_MODE=false php artisan serve --port=8011`). 390 px pendente: a janela do Chrome não redimensionou.

### Etapa 4 — Tela Relatórios (2026-12-14)

- Sem migrations. Tela `resources/views/pages/reports/index.blade.php`, rota `relatorios.index` (`/relatorios`).
- Seletor de mês extraído: trait `app/Support/Concerns/SelectsMonth.php` (`$month` com `?mes=`, `mountSelectsMonth`, `moveMonth`,
  `selectedMonth`, `isCurrentMonth`, `normalizeMonth`; chama `afterMonthMoved()` se a tela definir) e componente
  `x-month-picker` (`resources/views/components/month-picker.blade.php`). `pages/finance/index` passou a usar os dois.
- `app/Support/MonthlyReport.php` (só usa os repositórios, logo isolamento vem do Live): `totals(mês)` (completed = OS concluídas
  no mês; quotes_sent = orçamentos com `sent_at` no mês; quotes_approved = desses, os com status Aprovado; received; outstanding =
  o que falta das OS concluídas no mês), `approvedOutOfTen`, `comparison(atual, anterior, mêsAnterior)` ("+20% que novembro",
  "−25% ...", "Igual a novembro", "Novembro não teve", "Nada em novembro também"), `receivedByMonth` (6 meses), `topServices`, `topClients`
  (top 5 por client_name). `Formatter::monthName()` novo. Ícone `chart-bar` novo.
- Tela: 4 cartões (Serviços feitos, Orçamentos enviados + "N aceitos", Entrou, Falta receber) com comparação colorida
  (Falta receber: subir é vermelho), faixa "De cada 10 orçamentos, X foram aceitos", barras Tailwind dos últimos 6 meses
  (mês escolhido escuro e com valor; demais com valor no hover/title; tabela sr-only), listas "Serviços mais feitos" e
  "Clientes que mais pagaram", aviso de mês vazio.
- "Mais": grupo "Em breve" e constante `COMING_SOON` removidos; Relatórios entrou em "Seu dinheiro". Sidebar: item `relatorios` após Financeiro.
- Testes: `tests/Feature/ReportsTest.php` (9) e `tests/Feature/LiveReportsTest.php` (2); `MoreTest` ajustado. Suíte: 473 passando
  (numa primeira rodada 1 teste falhou de forma intermitente e passou nas seguintes; não identificado).
- Obs. testes: após `->call()` no Livewire, `assertSeeInOrder` compara contra JSON (acentos viram \uXXXX); usar `assertSee` para textos acentuados.
- Demo: só há pagamentos em dezembro, então as barras dos meses anteriores ficam vazias (não mexi nos dados para não quebrar FinanceTest).
- Verificação visual: 1440 px ok (Chrome, `WHATSAPP_LIVE_MODE=false php artisan serve --port=8012`). 390 px pendente: a janela do Chrome não redimensionou.

### Etapa 5 — Ligações e polimento (2026-12-14)

- Sem migrations. Início: cartão "Faturamento este mês" (soma das OS concluídas) virou "Entrou este mês" (pagamentos do mês,
  `PaymentRepository::totalInMonth`), chave `entrou`, leva a `financeiro.index`. Novo cartão "Falta receber R$ X"
  (`data-card="falta-receber"`, só aparece se houver valor) abaixo dos cartões de resumo, levando ao Financeiro;
  `Dashboard::outstandingTotal()` (recebe `PaymentRepository` no construtor). `ServiceOrderRepository::revenueThisMonth()` removido.
- Ajuda (`pages/more/help`): 3 perguntas novas (registrar pagamento, anotar gasto, quem ainda me deve) com atalhos.
- Demo: 6 pagamentos antigos sem OS ligada (ids 5–10, `seedPastPayment`, dia fixo em 1 a 5 meses atrás) para as barras
  de Relatórios: nov 1.260, out 1.350, set 720, ago 980, jul 540.
- Polimento 390 px: Financeiro — os 3 números cortavam ("R$ 1.5…"); agora Entrou/Gastei lado a lado e Sobrou na linha de baixo
  (`grid-cols-2 sm:grid-cols-3`), subtítulo encurtado ("Quanto entrou e quanto você gastou"), linha "forma · data · OS" das
  entradas/gastos quebra em vez de cortar. Relatórios — listas "Serviços mais feitos"/"Clientes que mais pagaram" estouravam a
  largura (trilha implícita do grid); corrigido com `grid-cols-1` e `min-w-0`.
- Testes: `HomeDashboardTest` (novos: entrou vem de pagamentos no dia 1, cartão falta receber aparece/some), `MoreTest` (ajuda),
  `FinanceTest` (novembro agora "Sobrou R$ 780,00"; novo teste "Faltou" em junho com gasto criado), `ReportsTest`
  (comparação e barras com o histórico). Suíte: 477 passando em 5 rodadas seguidas (instabilidade da Etapa 4 não reproduziu).
- Verificação visual: 390 px ok (iframes de 390 px dentro de `/robots.txt` no Chrome — páginas com scripts recarregavam o topo)
  em Início, Pagamento na OS, Financeiro, Anotar gasto, Relatórios e Ajuda; 1440 px ok (iframe de 1440 px em escala 0,9).
  Servidor: `WHATSAPP_LIVE_MODE=false php artisan serve --port=8015`.

## Bloqueios

(nenhum)
