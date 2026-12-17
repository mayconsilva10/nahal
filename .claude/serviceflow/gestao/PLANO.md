# ServiceFlow — Plano: Financeiro e Relatórios

> Fase 8 do roadmap (`public/docs/ServiceFlow_visao_e_escopo.md` §13 e §15), em versão **simples**.
> "Financeiro completo" e "Relatórios complexos" continuam fora (§12.3). **Equipe fica fora deste plano**
> (removida da tela "Mais" em 2026-12-14).

## Regras desta fase (obrigatórias em toda etapa)

1. **Agora há banco de dados.** O app já tem models, migrations e o padrão de dois repositórios por área:
   - `app/Support/Demo/<Area>Repository.php`: demonstração guardada na sessão (usada nos testes e sem WhatsApp conectado);
   - `app/Support/Live/Live<Area>Repository.php`: dados reais da organização (`CurrentOrganization`);
   - ligação em `app/Providers/AppServiceProvider.php` via `bindLiveRepository(...)`.
   Toda área nova segue esse mesmo padrão. As telas falam só com o repositório; nada de query nas views.
2. **Multi-tenant:** todo registro tem `organization_id`; testes provam que uma organização não vê dados de outra.
3. **Usuário com pouca aptidão tecnológica:** a tela deve ser entendida por uma criança de 8 anos.
   Frases curtas e cotidianas ("Entrou", "Falta receber", "Gastei"), sem termos contábeis (nada de
   "receita", "DRE", "fluxo de caixa", "conciliação"), poucos campos, uma ação principal por tela, botões grandes.
4. Valores em `R$ 1.234,56`, datas em dd/mm/aaaa, mês por extenso ("dezembro de 2026").
5. Reutilize os componentes existentes (`resources/views/components/`) e o estilo das telas de Orçamentos e
   Ordens de serviço. Componentes Livewire 4 de arquivo único em `resources/views/pages/...`, rotas em português.
6. Gráficos: só quando ajudam de verdade; preferir barras simples feitas com Tailwind (sem biblioteca nova).
   Leia a skill `dataviz` antes de desenhar qualquer gráfico.
7. Sem integrações novas (nada de cobrança automática, Pix, boleto ou envio de cobrança pelo WhatsApp).

## Validação mínima de cada etapa

1. Testes de feature (`php artisan test --compact` no arquivo da etapa e depois a suíte inteira).
2. `vendor/bin/pint --format agent <arquivos PHP alterados>` (o projeto não usa git, então `--dirty` não funciona).
3. `npm run build`.
4. Verificação visual em 390 px e 1440 px quando houver tela (Claude in Chrome, se disponível; senão, registrar como pendente).

---

## Etapa 1 — Recebimentos das ordens de serviço

**Objetivo:** saber quanto de cada serviço já foi pago.

- Migration + model `Payment` (+ factory): `organization_id`, `service_order_id` (nullable), `contact_id` (nullable),
  `client_name`, `amount`, `method` (enum: Pix, Dinheiro, Cartão, Transferência, Outro), `paid_at`, `notes` (nullable).
- Repositórios Demo + Live (`PaymentRepository` / `LivePaymentRepository`) com: registrar, remover (desfazer),
  listar por OS, total pago e quanto falta de uma OS.
- Na tela da OS (`pages/service-orders/show`): bloco "Pagamento" com situação **Pago / Pago em parte / Falta receber**,
  botão "Registrar pagamento" (valor já preenchido com o que falta, forma de pagamento, data = hoje) e lista do que já foi pago.
  Aceita pagamento parcial. Só aparece em OS não cancelada.
- Dados de demonstração coerentes: algumas OS concluídas pagas, uma paga em parte, uma sem pagamento.
- Testes: registrar total/parcial, validação (valor > 0 e ≤ falta, salvo confirmação), desfazer, isolamento entre organizações.

## Etapa 2 — Gastos

**Objetivo:** anotar o que saiu do bolso (material, combustível, ferramenta...).

- Migration + model `Expense` (+ factory): `organization_id`, `description`, `amount`, `category`
  (enum: Material, Combustível, Ferramenta, Alimentação, Outro), `spent_at`, `service_order_id` (nullable).
- Repositórios Demo + Live (`ExpenseRepository` / `LiveExpenseRepository`).
- Formulário "Anotar gasto" (o que foi, quanto, quando, tipo; ligar a uma OS é opcional) e editar/excluir.
  Ainda sem tela própria de lista: o formulário é aberto a partir da tela da Etapa 3; nesta etapa crie a rota do formulário.
- Testes: criar, editar, excluir, validação, isolamento entre organizações.

## Etapa 3 — Tela Financeiro

**Objetivo:** responder em 5 segundos "quanto entrou e quanto falta receber" (§7.9).

- Rota `/financeiro` (`financeiro.index`). Seletor de mês (anterior/próximo, começa no mês atual).
- Topo com 3 números grandes: **Entrou** (pagamentos do mês), **Gastei** (gastos do mês), **Sobrou** (entrou − gastei).
- Bloco **Falta receber**: OS concluídas com saldo em aberto (cliente, serviço, quanto falta, há quantos dias),
  cada uma levando à OS para registrar o pagamento. Total no topo do bloco.
- Abas simples **Entradas** e **Gastos** com a lista do mês; botão principal "Anotar gasto".
- Estados vazios amigáveis.
- Tirar "Financeiro" do grupo "Em breve" em `pages/more/index` e colocá-lo como item com link
  (grupo "Seu dinheiro" ou equivalente); adicionar na sidebar desktop após "Ordens de serviço".
- Testes: totais do mês, troca de mês, lista "Falta receber", links, isolamento entre organizações.

## Etapa 4 — Tela Relatórios

**Objetivo:** "como meu negócio está indo no mês" (§15 Relatórios), sem complicação.

- Rota `/relatorios` (`relatorios.index`), mesmo seletor de mês da Etapa 3 (extrair componente se fizer sentido).
- Cartões com comparação ao mês anterior ("+20% que novembro"):
  serviços feitos (OS concluídas), orçamentos enviados e aprovados (com "de cada 10 orçamentos, X foram aceitos"),
  quanto entrou, quanto falta receber.
- Barras simples: quanto entrou em cada um dos últimos 6 meses.
- Lista curta: serviços que mais foram feitos no mês (top 5) e melhores clientes do mês (top 5 por valor pago).
- Tirar "Relatórios" do "Em breve" (se o grupo ficar vazio, remover o grupo e a constante `COMING_SOON`) e adicionar na sidebar.
- Testes: cálculos com dados conhecidos (`Carbon::setTestNow()`), comparação com mês anterior, mês sem dados, isolamento.

## Etapa 5 — Ligações e polimento

- Início (dashboard): cartão "Falta receber R$ X" levando ao Financeiro (se houver valor em aberto).
  Verificar o que `revenueThisMonth()` mostra hoje e passar a usar pagamentos reais.
- Ajuda (`pages/more/help`): 2–3 perguntas simples sobre registrar pagamento e anotar gasto.
- Revisão de textos com a regra 3, acessibilidade (rótulos, foco, contraste), 390 px e 1440 px nas telas novas.
- Suíte inteira passando, build ok.
