# Landing page — roadmap (reestruturação de 2026-12-17)

## Etapa 1 — Auditoria (resumo)

- **Produto:** assistente de IA que atende o WhatsApp de pequenos prestadores de serviço (ar-condicionado, eletricista,
  encanador, diarista, chaveiro, informática, pintor, jardineiro). Recursos reais: atendimento no WhatsApp (modos
  "você revisa" / "responde sozinho"; desconto, reclamação e o que não souber passam para o dono), ensinar por voz
  (`/conhecimento`), orçamentos, agenda, ordens de serviço com fotos, clientes, financeiro e relatórios.
- **Público:** pouca aptidão tecnológica → texto simples, sem jargão (memória `serviceflow-low-tech-users-ux`).
- **Página anterior:** hero + 1 conversa fixa (ar-condicionado), 3 benefícios, 3 passos, preço, CTA. Faltava: problema,
  funcionalidades, controle/confiança, demonstração do painel, FAQ, navegação. Benefícios e passos repetiam o hero.
- **Tecnologia:** Blade + Tailwind v4 + Alpine (via Livewire). Animações em `resources/js/landing.js` e no fim de
  `resources/css/app.css`, com `prefers-reduced-motion`. Textos em `lang/pt_BR.json` e `lang/es.json` (a página
  existe em `/` e `/es`; teste `assertNoPortuguese` exige tradução).

## Etapa 2 — Nova estrutura e narrativa

1. Cabeçalho fixo: logo, âncoras (Como funciona, Recursos, Preço, Perguntas), Entrar, Testar grátis.
2. Hero: selo, frase forte (mantida), subtítulo concreto, CTA "Testar grátis" + "Ver como funciona", garantias
   (sem cartão, seu número, cancele quando quiser), link de WhatsApp comercial **se configurado**.
   À direita: **card dinâmico de WhatsApp** com 6 segmentos.
3. Faixa "Feito para quem presta serviço" (profissões atendidas).
4. Problema: 4 dores reais (resposta, orçamento à noite, agenda, dinheiro).
5. Como funciona: 4 passos (conta + WhatsApp → ensinar falando → ele atende → você acompanha).
6. Recursos: 6 cartões (nome, descrição, benefício).
7. Você no controle: 2 modos reais + diferenciais.
8. Demonstração: maquete da tela inicial (conversas, agenda de hoje, mês).
9. Preço (mantido). 10. Perguntas frequentes. 11. CTA final (+ WhatsApp se configurado). 12. Rodapé.

## Etapas 3–5 — Implementação

- `resources/views/landing.blade.php` (estrutura) + `resources/views/partials/landing/*.blade.php` (seções).
- Card dinâmico: `Alpine.data('landingSegments')` — troca automática, digitação, transição cruzada, chips de
  segmento clicáveis, botão pausar, pausa ao passar o mouse/foco, fora da tela e com a aba oculta; movimento reduzido
  mostra a conversa completa sem troca automática.
- WhatsApp comercial: `NAHALFLOW_SALES_WHATSAPP` (só dígitos com DDI) em `config/nahalflow.php`.

## Etapa 6 — Revisão

Testes (`LandingPageTest`), traduções, `npm run build`, navegador em 375 / 768 / 1366 px.
