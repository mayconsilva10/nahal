# ServiceFlow — Documento de Visão e Escopo do Produto

**Versão:** 1.1  
**Data:** 13/12/2026  
**Status:** Documento de definição inicial do produto

---

## 1. Visão geral

O **ServiceFlow** é um sistema de gestão simples e inteligente para prestadores de serviços autônomos e pequenas equipes.

Seu objetivo é organizar o trabalho que chega principalmente pelo WhatsApp, transformando conversas em clientes, oportunidades, orçamentos, compromissos e serviços acompanhados até a conclusão.

O produto não deve parecer um CRM empresarial complexo. Deve ser fácil de entender e usar por profissionais com diferentes níveis de familiaridade com tecnologia.

### Posicionamento

- **“Seu trabalho organizado. Sem complicação.”**
- **“Seu negócio começa no WhatsApp. Sua gestão acontece no ServiceFlow.”**

### Princípio central

O prestador não deve precisar aprender um sistema complexo para administrar o próprio negócio. A interface deve conduzi-lo por tarefas simples, com linguagem cotidiana, poucos passos, botões claros e possibilidade de falar em vez de digitar.

---

## 2. Público-alvo

Prestadores de serviços autônomos e pequenas equipes, por exemplo:

- Eletricistas.
- Técnicos de ar-condicionado.
- Encanadores.
- Pintores.
- Profissionais de manutenção.
- Prestadores de serviços de limpeza.
- Instaladores.
- Pequenos negócios de assistência técnica e reparos.

A arquitetura deve permitir atender diferentes segmentos sem exigir que o produto seja reconstruído para cada profissão.

Para validação comercial, é possível começar testando o produto com dois ou três perfis de prestadores, sem limitar permanentemente o mercado.

---

## 3. Problema que o ServiceFlow resolve

Muitos prestadores recebem pedidos pelo WhatsApp, mas têm dificuldade para:

- Organizar conversas e identificar novos clientes.
- Não perder pedidos de orçamento.
- Lembrar o que foi combinado.
- Controlar orçamentos enviados e aprovados.
- Organizar compromissos e serviços.
- Consultar o histórico de cada cliente.
- Manter informações de preços, serviços e regras comerciais.
- Acompanhar o que ainda precisa ser feito.

O ServiceFlow deve reduzir esse trabalho manual e centralizar as informações em um fluxo simples.

---

## 4. Proposta de valor e diferencial

O mercado já possui CRMs, caixas de entrada para WhatsApp e sistemas de gestão de serviços. O diferencial pretendido não é simplesmente oferecer mais funcionalidades.

O diferencial deve estar na combinação de:

1. **Simplicidade:** uso intuitivo, sem treinamento ou manual.
2. **WhatsApp como ponto de partida:** as oportunidades chegam pelas conversas que o prestador já utiliza.
3. **IA que conhece o negócio:** o assistente consulta serviços, preços, horários, região e regras previamente informados.
4. **Entrevista inteligente por voz:** o profissional explica como trabalha falando naturalmente.
5. **Transformação da conversa em trabalho organizado:** cliente → orçamento → aprovação → agendamento → execução → pagamento.

O produto deve evitar excesso de campos, jargões de CRM e processos administrativos desnecessários.

---

## 5. Plataformas e experiência

### 5.1 PWA

A primeira versão será uma **Progressive Web App (PWA)**, responsiva para:

- Android.
- iPhone.
- Desktop e notebook.

A mesma aplicação deverá funcionar em diferentes tamanhos de tela.

A PWA deve oferecer:

- Instalação na tela inicial quando suportada.
- Interface adaptada para celular e desktop.
- HTTPS.
- Manifest e service worker.
- Cache básico dos recursos necessários.
- Experiência offline limitada e segura.

Não depender de notificações push para receber mensagens do WhatsApp. O recebimento será feito pelo webhook no servidor. O comportamento de notificações PWA varia entre sistemas, especialmente no iOS.

Não armazenar mensagens sensíveis em cache offline sem uma necessidade clara.

A arquitetura pode ser preparada para uma futura adoção do Capacitor, caso seja necessário publicar aplicativos nativos. Não desenvolver dois aplicativos separados no início.

### 5.2 Princípios de UX

- Uma ação principal clara por tela.
- Poucas opções simultâneas.
- Botões grandes e áreas de toque confortáveis.
- Textos curtos e linguagem cotidiana.
- Formulários pequenos, divididos em etapas quando necessário.
- Campos opcionais quando a informação não for essencial.
- Uso de voz sempre que isso reduzir esforço.
- Confirmação clara antes de ações importantes.
- Estados vazios que expliquem o próximo passo.
- Mensagens de erro que indiquem como resolver o problema.

O sistema deve ser compreensível sem tutorial, treinamento ou manual.

---

## 6. Identidade visual

### Direção escolhida

- Estilo: **Clean / Minimalista**.
- Cor de marca: **grafite / dark**.
- Interpretação: grafite em elementos de marca, navegação e ações primárias; interface predominantemente clara, e não um aplicativo inteiro em dark mode.
- Tipografia: Inter.
- Componentes com cantos arredondados de aproximadamente 12 a 16 px.
- Ícones simples, preferencialmente outline.
- Sombras discretas e poucas cores simultâneas.

### Paleta proposta

| Uso | Cor |
|---|---|
| Grafite / marca | `#292D32` |
| Fundo | `#F5F6F7` |
| Superfícies e cartões | `#FFFFFF` |
| Texto secundário | `#737B85` |
| Sucesso | `#16865C` |
| Atenção | `#D99A32` |

A cor verde pode ser usada para sucesso e elementos relacionados ao WhatsApp. Âmbar deve indicar atenção, sem competir com a cor principal.

---

## 7. Navegação e telas

A proposta de navegação mobile é manter de quatro a cinco áreas principais. A quantidade final deve ser validada com testes de uso. Uma opção inicial é:

1. Início.
2. Mensagens.
3. Serviços.
4. Clientes.
5. Mais.

Se cinco itens deixarem a navegação apertada, mover Clientes para dentro de Mais e manter quatro opções.

### 7.1 Início

Objetivo: mostrar rapidamente o que exige atenção.

Conteúdo sugerido:

- Saudação.
- Resumo de novas mensagens.
- Orçamentos aguardando resposta.
- Próximos compromissos.
- Serviços em andamento.
- Lista “Precisa da sua atenção”.

Evitar gráficos e indicadores excessivos no MVP.

### 7.2 Mensagens

Caixa de entrada das conversas do WhatsApp.

Funcionalidades:

- Lista de conversas recentes.
- Busca.
- Identificação de contatos novos.
- Histórico de mensagens.
- Envio e recebimento de mensagens.
- Sugestões de resposta da IA.
- Acesso ao cadastro do cliente.
- Possibilidade futura de iniciar um orçamento a partir da conversa.

No celular, a conversa deve abrir em tela cheia. No desktop, pode ser usado um painel dividido entre lista e conversa.

### 7.3 Clientes

Lista simples de clientes, com:

- Nome.
- Telefone.
- Serviço ou interesse.
- Situação atual.
- Último contato.

O contato pode ser criado automaticamente quando uma nova pessoa envia uma mensagem, sem impedir que o prestador complete os dados depois.

### 7.4 Produtos e Serviços

Área para cadastrar o que o prestador oferece. Deve reunir produtos e serviços em uma mesma área, mas manter os dois tipos de cadastro separados.

#### Serviços

Campos possíveis:

- Nome do serviço.
- Descrição simples.
- Categoria.
- Tipo de preço:
  - Preço fixo.
  - A partir de determinado valor.
  - Sob avaliação.
- Valor, quando aplicável.
- Duração estimada (opcional).
- Região atendida (opcional).
- Observações e condições.
- Situação: ativo ou inativo.

#### Produtos

Campos possíveis:

- Nome.
- Descrição.
- Preço de venda.
- Custo (opcional).
- Estoque (opcional).
- Disponibilidade.
- Situação: ativo ou inativo.

Não exigir controle de estoque de quem apenas deseja cadastrar produtos e preços.

#### Cadastro por voz

O prestador poderá dizer, por exemplo:

> “Faço instalação de ar-condicionado a partir de 450 reais.”

A IA transforma a fala em uma proposta de cadastro, apresenta os dados identificados e pede confirmação antes de salvar.

### 7.5 Orçamentos

Funcionalidades previstas:

- Criar orçamento manualmente ou a partir de uma conversa.
- Selecionar cliente.
- Adicionar produtos e serviços.
- Informar quantidades, valores e condições.
- Aplicar desconto somente quando autorizado.
- Calcular subtotal e total.
- Enviar pelo WhatsApp (por template quando a janela de 24 horas estiver fechada; ver §10.8).
- Acompanhar situação:
  - Rascunho.
  - Enviado.
  - Aguardando resposta.
  - Aprovado.
  - Recusado.
  - Expirado ou cancelado, quando aplicável.

O orçamento aprovado poderá originar uma ordem de serviço.

### 7.6 Agenda

Funcionalidades previstas:

- Visualização de compromissos.
- Data e horário.
- Cliente relacionado.
- Endereço do atendimento.
- Serviço relacionado.
- Observações.
- Prevenção de conflitos de horário.
- Situação do compromisso.

A IA não deve confirmar um horário sem consultar a disponibilidade e respeitar as permissões configuradas.

### 7.7 Ordens de serviço

A ordem de serviço representa um trabalho aprovado que precisa ser executado.

Informações possíveis:

- Cliente.
- Endereço.
- Serviço contratado.
- Produtos ou materiais relacionados.
- Data prevista.
- Responsável, se houver equipe.
- Descrição do trabalho.
- Fotos e observações.
- Situação:
  - Aguardando execução.
  - Agendado.
  - Em andamento.
  - Concluído.
  - Cancelado.

A conclusão pode registrar observações, fotos e informações úteis para o histórico do cliente.

### 7.8 Detalhes do cliente

Uma página que reúna:

- Dados de contato.
- Endereços.
- Conversas.
- Orçamentos.
- Serviços realizados ou em andamento.
- Histórico de interações.

### 7.9 Mais

Área para funções de apoio:

- Produtos e Serviços, caso não estejam na navegação principal.
- Perfil do negócio.
- Conhecimento da IA.
- Configurações.
- Financeiro, quando implementado.
- Relatórios, quando implementados.
- Equipe, quando implementada.
- Ajuda e suporte.

---

## 8. Entrevista inteligente por voz

A entrevista por voz é uma parte importante da proposta do ServiceFlow.

### 8.1 Objetivo

Conhecer o negócio do prestador sem obrigá-lo a preencher um questionário longo. O profissional fala naturalmente e o sistema faz perguntas simples, uma por vez, construindo um perfil estruturado.

A entrevista não é treinamento ou fine-tuning do modelo. Ela coleta informações persistentes do negócio que serão consultadas pela IA durante os atendimentos.

### 8.2 Início da entrevista

Mensagem sugerida:

> “Vou conhecer um pouco sobre seu negócio para aprender como você trabalha e ajudar a atender seus clientes.”

Primeira pergunta:

> “Qual serviço você faz?”

O prestador poderá responder por voz ou texto.

### 8.3 Temas que a entrevista pode abordar

A entrevista deve ser adaptativa. Não é necessário perguntar tudo a todos.

- Atividade principal.
- Serviços oferecidos.
- Serviços que não realiza.
- Produtos comercializados.
- Como calcula preços e orçamentos.
- Região de atendimento e deslocamento.
- Horários de trabalho.
- Atendimento de emergência.
- Formas de pagamento.
- Garantias.
- Cancelamentos e condições comerciais.
- Estilo de comunicação com clientes.
- Objetivos e limites da IA.

### 8.4 Exemplo de conversa

**Prestador:** “Sou técnico de ar-condicionado e faço instalação e manutenção.”

**Assistente:** “Você trabalha com instalação de aparelhos novos e também com manutenção de equipamentos que já estão instalados?”

**Prestador:** “Sim, faço os dois.”

**Assistente:** “Na instalação, você costuma cobrar um valor fixo ou precisa avaliar o local antes de passar o orçamento?”

**Prestador:** “Depende do local.”

**Assistente:** “Entendi. Então vou configurar a IA para não informar um preço definitivo sem conhecer as condições da instalação.”

### 8.5 Experiência de voz

A interface deve oferecer:

- Botão de microfone grande.
- Indicação visual de gravação.
- Transcrição automática.
- Possibilidade de revisar e corrigir a transcrição.
- Resposta por texto e, quando viável, por áudio.
- Uma pergunta por vez.
- Confirmação do que foi entendido.
- Alternativa de digitação.
- Tratamento claro de permissões negadas e falhas de gravação.
- Possibilidade de interromper e retomar a entrevista.

### 8.6 Perfil estruturado gerado

A entrevista deve produzir um perfil de negócio com:

- Nome e atividade.
- Serviços oferecidos e restrições.
- Produtos.
- Região atendida.
- Horários.
- Preços e regras de orçamento.
- Formas de pagamento.
- Garantias e condições.
- Tom de comunicação.
- Permissões e limites da IA.
- Informações pendentes.
- Origem de cada informação.
- Grau de confirmação.
- Histórico de alterações.

Ao final, apresentar um resumo simples e pedir confirmação. Informações incertas ou ausentes devem ficar marcadas como pendentes, e não ser inventadas.

### 8.7 Aprendizado contínuo

A IA poderá identificar informações novas durante as conversas, mas não deve transformar automaticamente qualquer comentário em regra comercial.

Exemplo: se o prestador mencionar uma taxa de deslocamento, o sistema pode perguntar:

> “Você quer que eu considere essa taxa como regra padrão nos próximos atendimentos?”

Alterações de preço, garantia, política comercial e compromissos precisam de confirmação humana.

---

## 9. Assistente de IA

### 9.1 Papel da IA

A IA deve ajudar a compreender mensagens, identificar oportunidades, consultar o conhecimento aprovado do negócio e sugerir respostas.

Ela não deve inventar:

- Nome de cliente.
- Serviço oferecido.
- Preço.
- Endereço.
- Disponibilidade.
- Garantia.
- Prazo.
- Compromisso.

Quando faltar informação, deve perguntar ao prestador ou encaminhar o atendimento para uma pessoa.

### 9.2 Modos de autonomia

**Modo 1 — Assistente**

- Analisa mensagens.
- Sugere respostas.
- O prestador revisa e envia.

Este é o modo recomendado para o primeiro lançamento.

**Modo 2 — Copiloto**

- Responde automaticamente situações simples e previamente autorizadas.
- Encaminha casos especiais ao prestador.

**Modo 3 — Autônomo**

- Conduz atendimentos autorizados.
- Segue regras e limites configurados.
- Transfere exceções para o prestador.

Esse modo deve ser considerado somente depois de existir conhecimento aprovado, permissões explícitas, testes e registros de auditoria.

### 9.3 Permissões configuráveis

O prestador poderá autorizar a IA a:

- Cumprimentar clientes.
- Identificar o serviço procurado.
- Perguntar dados faltantes.
- Informar serviços cadastrados.
- Informar horários cadastrados.
- Consultar e informar preços aprovados.
- Encaminhar a conversa para atendimento humano.

A IA não deve, sem autorização específica:

- Conceder descontos.
- Confirmar agendamentos.
- Assumir compromissos.
- Alterar regras comerciais.
- Realizar operações financeiras.

### 9.4 Situações que exigem atendimento humano

- Pedido de desconto.
- Reclamação.
- Informação incerta ou ausente.
- Preço não cadastrado.
- Agendamento que exige confirmação.
- Conflito de informações.
- Solicitação fora das regras do negócio.

---

## 10. Integração com WhatsApp

### 10.1 Tecnologia

Utilizar a **WhatsApp Business Platform / Cloud API oficial da Meta**.

Não utilizar bibliotecas que simulam o WhatsApp Web, como Baileys ou whatsapp-web.js, como base de um SaaS comercial. Essas abordagens podem gerar instabilidade e risco de bloqueio.

### 10.2 Número do prestador

A conta pessoal do WhatsApp não se conecta diretamente à Cloud API. O profissional deverá utilizar uma configuração compatível com o WhatsApp Business.

A possibilidade de coexistência entre o aplicativo WhatsApp Business e a Cloud API depende de elegibilidade e configuração suportadas pela Meta. Não assumir que todo número será elegível.

### 10.3 Etapas gerais de configuração

**Configuração da plataforma (uma única vez, feita pelo ServiceFlow):**

1. Criar ou utilizar um portfólio empresarial na Meta e concluir a verificação do negócio.
2. Criar um aplicativo do tipo Business no Meta for Developers.
3. Adicionar o produto WhatsApp.
4. Começar com o número de teste disponibilizado pela Meta.
5. Configurar e validar o webhook único da plataforma.
6. Configurar o **Embedded Signup** e obter as permissões necessárias na revisão do aplicativo pela Meta (`whatsapp_business_management` e `whatsapp_business_messaging`), atuando como provedor de tecnologia.

**Conexão do número de cada prestador (feita pelo próprio prestador, dentro do ServiceFlow):**

1. O prestador toca em “Conectar WhatsApp”.
2. O fluxo de **Embedded Signup** da Meta é aberto.
3. O prestador entra com a conta Meta dele, escolhe ou cria a conta do WhatsApp Business e confirma o número.
4. O ServiceFlow recebe o código de autorização e o troca por um token de acesso daquela conta.
5. O ServiceFlow registra o número na organização do prestador e inscreve o aplicativo para receber os eventos daquela conta do WhatsApp Business.
6. A tela mostra o resultado (conectado, pendente ou com erro) e, em caso de problema, o que o prestador precisa fazer.

O prestador não deve precisar acessar o Meta for Developers nem copiar tokens ou identificadores manualmente.

### 10.4 Credenciais e configuração

O ServiceFlow é um SaaS: cada prestador conecta o **próprio número**. Por isso, as credenciais são separadas em dois níveis.

**Nível da plataforma: variáveis de ambiente (únicas para todo o sistema)**

```env
WHATSAPP_APP_ID=
WHATSAPP_APP_SECRET=
WHATSAPP_VERIFY_TOKEN=
WHATSAPP_CONFIG_ID=
WHATSAPP_GRAPH_API_VERSION=
```

- `WHATSAPP_APP_SECRET`: valida a assinatura dos webhooks e é usado na troca do código do Embedded Signup.
- `WHATSAPP_VERIFY_TOKEN`: usado na verificação inicial do webhook.
- `WHATSAPP_CONFIG_ID`: configuração do Embedded Signup.

**Nível da organização: banco de dados (uma conexão por prestador)**

A tabela `whatsapp_accounts` guarda, para cada organização:

- `organization_id`.
- `business_account_id` (WABA ID).
- `phone_number_id`.
- Número exibido e nome verificado.
- `access_token`, **sempre criptografado**.
- Situação da conexão (conectado, pendente, desconectado, com erro).
- Data da conexão e da última verificação.

Regras:

- Não armazenar token, `phone_number_id` ou WABA de prestadores no `.env`. Isso limitaria o sistema a um único número e exigiria um novo deploy a cada cliente.
- O webhook é único para todos os prestadores. Cada evento é associado à organização pelo `phone_number_id` informado no evento.
- O envio de mensagens usa sempre o token e o número da organização à qual a conversa pertence.
- Tokens nunca devem aparecer em logs, respostas da API ou na interface.
- Durante o desenvolvimento, o número de teste da Meta pode ser cadastrado como uma conta comum em `whatsapp_accounts` por meio de um seeder ou comando, sem caminho especial no código.

### 10.5 Endpoints Laravel ilustrativos

```php
Route::get('/webhooks/whatsapp', [
    WhatsAppWebhookController::class,
    'verify'
]);

Route::post('/webhooks/whatsapp', [
    WhatsAppWebhookController::class,
    'receive'
]);
```

### 10.6 Fluxo inicial de recebimento

1. Cliente envia uma mensagem.
2. Meta envia o evento ao webhook Laravel.
3. Laravel valida a requisição.
4. O sistema identifica a organização pelo `phone_number_id` do evento e o telefone do remetente.
5. Verifica se o contato já existe.
6. Salva a mensagem e o histórico.
7. Encaminha a análise para uma fila.
8. A IA interpreta a intenção, quando habilitada.
9. O sistema registra uma oportunidade quando aplicável.
10. A conversa aparece na caixa de entrada.

### 10.7 Requisitos técnicos

- Webhook HTTPS.
- Verificação inicial do webhook.
- Validação de assinatura.
- Idempotência e deduplicação de eventos.
- Processamento assíncrono por filas.
- Registro de falhas e tentativas.
- Tratamento de status de mensagens.
- Separação dos dados por organização.

O primeiro objetivo técnico da integração deve ser receber uma mensagem real e salvá-la corretamente. A IA deve ser adicionada depois que esse fluxo estiver estável.

### 10.8 Janela de atendimento de 24 horas e templates

A Meta só permite enviar mensagens livres (texto digitado, sugestões da IA, arquivos) dentro da **janela de atendimento de 24 horas**, contada a partir da última mensagem recebida do cliente. Cada nova mensagem do cliente reabre a janela.

Fora da janela, só é possível enviar **templates de mensagem aprovados pela Meta**. O cliente pode responder ao template, o que abre uma nova janela.

Impactos no produto:

- Cada conversa deve guardar o horário da última mensagem recebida do cliente, e o sistema deve saber se a janela está aberta ou fechada.
- A tela da conversa deve mostrar quando a janela está perto de fechar ou já fechou. Com a janela fechada, o campo de texto livre dá lugar à escolha de um template.
- A IA não deve sugerir mensagens livres para conversas com a janela fechada.
- Envios que costumam acontecer depois de 24 horas precisam de templates, por exemplo:
  - Envio ou reenvio de orçamento.
  - Lembrete de orçamento aguardando resposta.
  - Confirmação e lembrete de agendamento.
  - Aviso de serviço concluído.
  - Retomada de contato.
- O ServiceFlow deve oferecer templates prontos e simples, em linguagem cotidiana, para o prestador usar sem precisar entender o processo da Meta. Os templates são registrados na conta do WhatsApp Business do prestador e passam por aprovação da Meta.
- Templates têm categorias (utilidade, marketing, autenticação) e podem ter custo por mensagem, conforme a tabela vigente da Meta. Esse custo deve ser considerado nos planos e limites de uso (§17).
- O sistema deve tratar templates reprovados, pausados ou desativados pela Meta e informar o prestador de forma clara.

### 10.9 Templates prontos do lançamento

#### Regras gerais

- **Categoria:** todos são de **utilidade**. Cada um trata de um pedido, orçamento, agendamento ou serviço específico do cliente, sem conteúdo promocional. A Meta pode reclassificar um template. Se isso acontecer, o sistema registra a nova categoria e avisa o prestador.
- **Idioma:** `pt_BR`.
- **Nomes:** em `snake_case`, iguais em todas as contas.
- **Registro automático:** ao conectar o número (§10.3), o ServiceFlow cria os templates na conta do WhatsApp Business do prestador e acompanha a aprovação. O prestador não precisa fazer nada.
- **Texto fixo no lançamento:** o prestador não edita o texto dos templates. Isso mantém a aprovação previsível. A personalização acontece pelas variáveis.
- **Variáveis:**
  - O texto nunca começa nem termina com uma variável, e duas variáveis nunca ficam juntas (exigência da Meta).
  - Os valores não podem ter quebras de linha nem espaços repetidos. O sistema os limpa antes do envio.
  - Quando o nome do cliente não estiver cadastrado, usar o nome do perfil do WhatsApp. Se nem esse existir, usar “cliente”.
- **Botões:** são botões de resposta rápida. Tocar em um botão reabre a janela de 24 horas, e a resposta chega como mensagem na conversa.
- **Ações dos botões:** nenhuma resposta do cliente executa uma ação crítica sozinha. Por exemplo, “Aprovar orçamento” marca o orçamento como **aprovado pelo cliente** e avisa o prestador, mas não cria ordem de serviço nem agendamento sem a confirmação dele.
- **Disponibilidade por fase:** cada template só fica disponível quando a área correspondente existir no produto (§12 e §13).

#### Resumo

| # | Nome | Quando usar | Fase |
|---|---|---|---|
| 1 | `retomar_atendimento` | Responder um cliente depois que a janela fechou | MVP |
| 2 | `solicitar_informacoes` | Pedir dados que faltam para seguir com o pedido | MVP |
| 3 | `orcamento_enviado` | Enviar um orçamento (com PDF) | Orçamentos |
| 4 | `lembrete_orcamento` | Lembrar de um orçamento sem resposta | Orçamentos |
| 5 | `agendamento_confirmado` | Informar data, hora e local do atendimento | Agenda |
| 6 | `lembrete_agendamento` | Lembrar do atendimento no dia anterior | Agenda |
| 7 | `servico_concluido` | Avisar que o serviço foi concluído | Ordens de serviço |

#### 1. `retomar_atendimento` — MVP

Uso: o prestador quer responder uma conversa cuja janela de 24 horas já fechou. É o template mais importante do MVP, porque muitos prestadores respondem fora do prazo.

> Olá, {{1}}! Aqui é {{2}}. Estou retornando sobre o seu pedido de {{3}}. Podemos continuar o atendimento por aqui?

- {{1}} nome do cliente · {{2}} nome do negócio · {{3}} serviço de interesse (ou “atendimento”, se não identificado).
- Botões: **Sim, vamos continuar** · **Não preciso mais**.
- “Não preciso mais” marca a oportunidade como encerrada pelo cliente, e o prestador pode reabrir.

#### 2. `solicitar_informacoes` — MVP

Uso: faltam dados para seguir com o pedido, como endereço, fotos do local ou modelo do equipamento.

> Olá, {{1}}! Aqui é {{2}}. Para continuar com o seu pedido de {{3}}, preciso de algumas informações: {{4}}. Pode me responder por aqui?

- {{4}} lista curta do que falta, em uma linha (ex.: “endereço completo e uma foto do local”).
- Botão: **Vou responder**.

#### 3. `orcamento_enviado` — fase de Orçamentos

Uso: enviar um orçamento fora da janela. Dentro da janela, o orçamento pode ser enviado como mensagem comum com o PDF anexado.

- Cabeçalho: documento PDF do orçamento.

> Olá, {{1}}! Segue o orçamento de {{2}} para {{3}}, no valor total de {{4}}. Ele é válido até {{5}}. Qualquer dúvida, é só responder esta mensagem.

- {{2}} nome do negócio · {{3}} descrição curta do serviço · {{4}} valor formatado (ex.: “R$ 450,00”) · {{5}} data de validade.
- Botões: **Aprovar orçamento** · **Tenho dúvidas** · **Não tenho interesse**.

#### 4. `lembrete_orcamento` — fase de Orçamentos

Uso: lembrete de um orçamento sem resposta. É enviado pelo prestador ou sugerido pelo sistema, nunca enviado automaticamente sem autorização (§9.3).

> Olá, {{1}}! O orçamento de {{2}} que enviamos para {{3}} ainda está aguardando sua resposta. Ele é válido até {{4}}. Posso ajudar com alguma dúvida?

- Botões: **Aprovar orçamento** · **Tenho dúvidas** · **Não tenho interesse**.
- Limite: no máximo um lembrete por orçamento no lançamento.

#### 5. `agendamento_confirmado` — fase de Agenda

Uso: informar o cliente de um agendamento confirmado pelo prestador.

> Olá, {{1}}! Seu atendimento de {{2}} com {{3}} está marcado para {{4}}, às {{5}}, no endereço {{6}}. Se precisar remarcar, é só avisar por aqui.

- {{4}} data por extenso (ex.: “terça-feira, 15/12”) · {{5}} horário · {{6}} endereço resumido.
- Botões: **Confirmo** · **Preciso remarcar**.

#### 6. `lembrete_agendamento` — fase de Agenda

Uso: lembrete enviado no dia anterior ao atendimento, quando o prestador ativar essa opção.

> Olá, {{1}}! Passando para lembrar do seu atendimento de {{2}} com {{3}} amanhã, às {{4}}, no endereço {{5}}. Está tudo certo?

- Botões: **Está confirmado** · **Preciso remarcar**.

#### 7. `servico_concluido` — fase de Ordens de serviço

Uso: registrar com o cliente que o serviço foi concluído.

> Olá, {{1}}! O serviço de {{2}} foi concluído por {{3}}. Obrigado pela confiança! Se precisar de algo, é só responder esta mensagem.

- Sem botões no lançamento.

#### Fora do lançamento

Ficam para depois, porque tendem a ser classificados como marketing ou dependem de áreas futuras:

- Pedido de avaliação.
- Promoções e campanhas.
- Lembretes de manutenção periódica.
- Cobrança e confirmação de pagamento.
- Templates com texto editado pelo próprio prestador.

---

## 11. Fluxo comercial principal

O fluxo que deve orientar a experiência e a arquitetura é:

```text
Cliente envia mensagem
        ↓
Mensagem recebida pelo WhatsApp
        ↓
Contato identificado ou criado
        ↓
Conversa organizada no ServiceFlow
        ↓
IA identifica a necessidade
        ↓
Oportunidade / pedido de orçamento
        ↓
Orçamento criado e enviado
        ↓
Cliente aprova
        ↓
Agendamento
        ↓
Ordem de serviço
        ↓
Execução do trabalho
        ↓
Conclusão
        ↓
Pagamento e histórico do cliente
```

Nem todas as etapas precisam ser automatizadas. O sistema deve permitir que o prestador intervenha e confirme ações importantes.

---

## 12. Escopo do MVP

O MVP deve validar se o prestador consegue organizar melhor os atendimentos que chegam pelo WhatsApp e se a entrevista por voz e a IA realmente reduzem o trabalho manual.

### 12.1 Incluído no MVP

- Cadastro e autenticação.
- Cadastro inicial do negócio.
- Entrevista inteligente por voz e texto.
- Perfil de conhecimento do negócio.
- Cadastro de produtos e serviços.
- Integração oficial com WhatsApp Cloud API.
- Conexão do número do prestador pelo Embedded Signup.
- Controle da janela de 24 horas e envio de templates básicos.
- Recebimento e armazenamento de mensagens.
- Identificação e cadastro de contatos.
- Histórico de conversas.
- Caixa de entrada.
- Análise de mensagens pela IA.
- Identificação de possíveis clientes e oportunidades.
- Sugestões de resposta com aprovação humana.
- Configurações básicas de permissões da IA.

### 12.2 Prioridade de evolução próxima

- Orçamentos.
- Agenda.
- Ordens de serviço.
- Histórico comercial completo do cliente.

Essas áreas são essenciais para completar o fluxo de trabalho, mas podem ser entregues em etapas, após validar o núcleo do MVP.

### 12.3 Fora do primeiro MVP

- Atendimento em grupos do WhatsApp.
- Campanhas em massa.
- Automação complexa.
- Atendimento multicanal.
- Financeiro completo.
- Estoque avançado.
- Gestão avançada de equipes.
- Relatórios complexos.
- Autonomia irrestrita da IA.

---

## 13. Roadmap sugerido

| Fase | Entrega |
|---|---|
| 1 | Interface, navegação, cadastro e onboarding |
| 2 | Entrevista por voz e perfil do negócio |
| 3 | Cadastro de produtos e serviços |
| 4 | WhatsApp: conexão, webhook, mensagens e contatos |
| 5 | IA: análise de mensagens, oportunidades e sugestões |
| 6 | Orçamentos |
| 7 | Agenda e ordens de serviço |
| 8 | Financeiro, relatórios e equipe |

A ordem poderá ser ajustada conforme testes com prestadores e dificuldades técnicas encontradas.

---

## 14. Tecnologia e arquitetura

### 14.1 Stack definida

- Backend: Laravel 12.
- Linguagem: PHP 8.2 ou superior.
- Interface: Livewire 3, Volt, Blade e Tailwind CSS.
- Formato de entrega: PWA.
- Banco de dados: MySQL como opção inicial sugerida, ainda sujeito à confirmação.
- Filas: driver database no início; Redis quando volume e necessidade justificarem.
- WhatsApp: Meta WhatsApp Business Platform / Cloud API.
- IA: Claude API inicialmente.
- Abstração de provedor de IA para permitir trocar ou adicionar fornecedores no futuro.

### 14.2 Arquitetura

Começar com um **monólito modular Laravel**, em uma única aplicação. Não adotar microsserviços no MVP.

Organizar o código por domínios conforme a aplicação crescer. Não criar antecipadamente módulos vazios para todas as funcionalidades futuras.

Áreas iniciais possíveis:

- Identity.
- Organizations.
- Customers.
- Inbox.
- WhatsApp.
- Leads.
- BusinessProfile.
- AI.

Orçamentos, agenda, ordens de serviço, financeiro e equipe podem ser incorporados quando entrarem no produto.

### 14.3 Entidades de dados iniciais

Modelo conceitual inicial:

- `users`
- `organizations`
- `organization_members`
- `whatsapp_accounts`
- `contacts`
- `conversations`
- `messages`
- `leads`
- `products`
- `services`
- `business_profiles`
- `business_profile_versions`
- `knowledge_items`
- `ai_interviews`
- `interview_messages`
- `interview_answers`
- `ai_policies`
- `ai_permissions`
- `whatsapp_templates` (template, idioma, categoria e situação de aprovação por conta do WhatsApp)

Entidades futuras:

- `quotes`
- `quote_items`
- `appointments`
- `work_orders`
- `work_order_items`
- `payments`
- `expenses`
- `inventory_movements`
- `team_members`

Os nomes são referências conceituais; o desenho definitivo deve considerar relações, normalização, auditoria e necessidades reais da implementação.

### 14.4 Multi-tenancy

O sistema deverá separar os dados por organização.

Requisitos:

- Cada registro de negócio deve estar associado à organização correta.
- Policies e autorização devem proteger todos os acessos.
- Testes devem verificar que uma organização não consegue acessar dados de outra.
- A IA deve receber apenas o contexto autorizado da organização e da conversa.
- Credenciais e contas do WhatsApp devem ser vinculadas corretamente à organização.

Evitar soluções complexas de multi-tenancy antes de haver necessidade comprovada, mas não deixar o isolamento de dados para depois.

### 14.5 Processamento de IA

Separar responsabilidades:

1. **Entrevistador:** controla as etapas e perguntas da entrevista.
2. **Extrator de conhecimento:** transforma fala e transcrições em dados estruturados.
3. **Validador:** identifica lacunas, ambiguidades e contradições.
4. **Perfil do negócio:** mantém o conhecimento aprovado.
5. **Assistente de atendimento:** consulta o conhecimento aprovado para ajudar nas conversas.
6. **AI Provider:** abstrai a comunicação com fornecedores de IA.

Guardar separadamente:

- Resposta original.
- Transcrição.
- Dados extraídos.
- Fonte da informação.
- Estado de confirmação.
- Versão do perfil.
- Histórico de alterações.

Não confundir contexto persistente do negócio com treinamento ou fine-tuning do modelo.

---

## 15. Gestão do negócio — evolução futura

Depois de validar o fluxo principal, o ServiceFlow poderá incorporar:

### Financeiro

- Receitas.
- Despesas.
- Pagamentos recebidos.
- Valores pendentes.
- Relação entre pagamento, orçamento e serviço.

### Estoque

- Quantidade de produtos.
- Entradas e saídas.
- Produtos utilizados em serviços.
- Alertas de baixo estoque.

O controle de estoque deve ser opcional, pois nem todo prestador vende ou armazena produtos.

### Relatórios

- Serviços realizados.
- Orçamentos enviados e aprovados.
- Faturamento.
- Valores pendentes.
- Desempenho por período.

### Equipe

- Cadastro de funcionários.
- Permissões.
- Responsáveis por serviços.
- Distribuição de atendimentos.
- Agenda por profissional.

### Pós-venda

- Avaliações.
- Garantias.
- Retorno ao cliente.
- Histórico de manutenção.
- Lembretes de acompanhamento.

---

## 16. Requisitos de segurança, privacidade e operação

Além das funcionalidades, o produto precisa prever:

- Autenticação segura.
- Autorização por organização e usuário.
- Isolamento multi-tenant.
- Proteção de credenciais e tokens.
- Validação de webhooks.
- Logs e auditoria de ações importantes.
- Registro das ações executadas pela IA.
- Consentimento e transparência no tratamento de dados.
- Política de retenção e exclusão de dados.
- Adequação à LGPD.
- Rotinas de backup e recuperação.
- Monitoramento de filas e integrações.
- Tratamento de indisponibilidade de serviços externos.
- Canal de suporte.

Ações críticas devem ser registradas, incluindo quem autorizou, o que foi executado e quando.

---

## 17. Modelo comercial e validação

O produto deverá prever futuramente:

- Planos de assinatura.
- Período de teste.
- Limites de uso.
- Cobrança recorrente.
- Cancelamento.
- Gestão de assinaturas.

Não definir preços ou limites sem validação de custos e disposição de pagamento dos clientes.

Antes de investir meses no desenvolvimento completo:

1. Entrevistar prestadores de diferentes segmentos.
2. Entender como recebem e organizam pedidos atualmente.
3. Observar como fazem orçamentos e acompanham serviços.
4. Testar protótipos com tarefas reais.
5. Comparar soluções concorrentes.
6. Validar se pagariam pela solução e por quais benefícios.

Produtos e empresas mencionados como referências para pesquisa de mercado incluem Ollow, Dialogix, Allou.app, Vennda, Prestto, ServiçoUp, Auvo, Jobber, Housecall Pro, Workiz, ServiceM8 e HubSpot. A lista não representa uma análise competitiva concluída nem afirma exclusividade de mercado.

---

## 18. Decisões já estabelecidas

- O produto se chamará **ServiceFlow**.
- O público são prestadores de serviços e pequenas equipes.
- O foco é simplicidade e facilidade de uso.
- A conversa do WhatsApp será o principal ponto de entrada de oportunidades.
- A primeira plataforma será uma PWA responsiva.
- A stack inicial será Laravel 12, PHP 8.2+, Livewire 3, Volt, Blade e Tailwind.
- A integração de WhatsApp será pela API oficial da Meta.
- Cada prestador conectará o próprio número pelo Embedded Signup.
- Credenciais de cada prestador ficarão no banco, criptografadas; o `.env` guardará apenas as credenciais da plataforma.
- O canal de atendimento será exclusivamente o WhatsApp.
- O lançamento terá sete templates de utilidade com texto fixo, liberados conforme a fase (§10.9).
- Claude API será o primeiro provedor de IA considerado.
- A arquitetura inicial será um monólito modular.
- A entrevista inteligente por voz é parte importante da experiência.
- Produtos e serviços terão uma área unificada, com cadastros separados.
- A IA deverá consultar informações aprovadas e não inventar dados comerciais.
- O primeiro modo de atendimento será Assistente, com aprovação humana.
- O desenvolvimento deve acontecer em etapas, sem implementar todo o sistema de uma vez.
- UX e fluxos devem ser definidos antes da implementação completa.

---

## 19. Pontos ainda a decidir

As questões abaixo precisam ser validadas antes ou durante o planejamento técnico:

1. Nome, domínio e disponibilidade da marca ServiceFlow.
2. País e mercado inicial de lançamento.
3. Banco de dados definitivo.
4. Quantidade de usuários e modelo de organizações no primeiro plano.
5. Se a navegação terá quatro ou cinco itens.
6. Quais recursos de orçamento, agenda e ordem de serviço entram no primeiro lançamento comercial.
7. Modelo de cobrança e limites de uso.
8. Textos finais dos templates, depois do teste com prestadores reais.
9. Quais recursos de voz serão processados no navegador e quais dependerão de serviços externos.
10. Quais fornecedores de transcrição e síntese de voz serão utilizados.
11. Como serão tratados consentimento, retenção e exclusão de conversas.
12. Quais segmentos serão usados nos primeiros testes com clientes.

---

## 20. Próximos passos recomendados

A sequência recomendada é:

1. Fechar o mapa de navegação e os fluxos principais.
2. Detalhar o onboarding e a entrevista por voz, incluindo estados de gravação, transcrição, revisão e retomada.
3. Definir o modelo de dados mínimo para organizações, perfil do negócio, produtos, serviços, contatos e mensagens.
4. Implementar a interface navegável com dados fictícios.
5. Testar a experiência com prestadores reais.
6. Implementar autenticação, organizações e isolamento de dados.
7. Integrar WhatsApp Cloud API e validar o recebimento de mensagens.
8. Adicionar a análise de IA em modo assistente.
9. Validar o MVP antes de ampliar para gestão comercial completa.

### Regra de escopo

Cada nova funcionalidade deve responder a uma pergunta: **ela ajuda o prestador a atender melhor, organizar o trabalho ou concluir um serviço?**

Se não ajudar diretamente um desses objetivos, deve ser avaliada para uma etapa posterior.

---

## 21. Resumo executivo

O ServiceFlow pretende ser um assistente inteligente de negócios para prestadores de serviços.

O WhatsApp recebe as oportunidades. A IA entende as mensagens e consulta o conhecimento do negócio. O ServiceFlow organiza clientes, produtos, serviços e, progressivamente, orçamentos, agenda, ordens de serviço e pagamentos.

A experiência deve ser simples o suficiente para que o prestador consiga usar o sistema sem treinamento, inclusive respondendo por voz.

O MVP deve provar três coisas:

1. Que o sistema consegue organizar os atendimentos que chegam pelo WhatsApp.
2. Que a entrevista por voz consegue construir um perfil de negócio útil e confiável.
3. Que a IA consegue ajudar no atendimento sem inventar informações nem retirar do prestador o controle das decisões importantes.

**Direção do produto:** menos tarefas administrativas, menos oportunidades perdidas e mais organização do trabalho.
