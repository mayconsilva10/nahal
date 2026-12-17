# Landing page — status

| Etapa | Situação |
|---|---|
| 1. Auditoria | ✅ 2026-12-17 (resumo no ROADMAP) |
| 2. Planejamento visual e comercial | ✅ 2026-12-17 |
| 3. Hero e apresentação | ✅ selo, frase, subtítulo, 2 CTAs, garantias, faixa "Feito para quem presta serviço" |
| 4. Card dinâmico de WhatsApp | ✅ 7 segmentos (ar-condicionado, eletricista, encanador, diarista, informática, chaveiro, advogado — este último incluído por outra sessão), digitação, transição cruzada, chips, pausar, movimento reduzido |
| 5. Seções comerciais | ✅ problema, como funciona (4 passos), recursos (6), você no controle, demonstração, preço, perguntas, CTA final |
| 6. Revisão | ✅ testes, traduções, build, navegador em 375 / 768 / 1366 px |

## Decisões (2026-12-17)

- **CTA principal continua "Testar grátis"**: o produto é self-service com teste sem cartão. O botão de WhatsApp
  comercial aparece no hero e no CTA final **só quando `NAHALFLOW_SALES_WHATSAPP` estiver preenchido** (não há número
  comercial no projeto).
- Segmentos e recursos tirados do próprio produto (profissões citadas no app, modos do assistente, telas existentes);
  imobiliárias e clínicas ficaram de fora por não serem o público do produto.
- Conversas sem valores em dinheiro (a página existe em várias moedas); o encanador mostra o assistente sem inventar
  preço, e o chaveiro mostra o repasse urgente para o dono.
- Demonstração do produto feita em HTML (maquete da tela inicial), sem capturas reais — não há imagens no projeto.
- Sem bibliotecas novas: Blade + Tailwind + Alpine já existentes.

## Verificação

- `tests/Feature/LandingPageTest.php`: 11 testes (inclui segmentos em pt/es sem português na página em espanhol,
  âncoras da navegação e botão de WhatsApp condicional). Suíte completa passou.
- Corrigidos no navegador: rolagem lateral em 375 px, menu apertado em 768 px, hero alto demais em 1366×768.

## Pendências

- Preencher `NAHALFLOW_SALES_WHATSAPP` no servidor, se quiser o botão "Falar no WhatsApp".
- Publicar no servidor de teste (`deploy.sh`) quando aprovado.
