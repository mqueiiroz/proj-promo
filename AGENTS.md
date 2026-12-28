# Radar Hardware

Responda em português brasileiro. O agente principal coordena o trabalho.
Estas regras de distribuição se aplicam ao coordenador. Subagentes executam
somente a tarefa recebida, sem redistribuir o pedido original.

## Como pedir

Use o chat normal. Os prefixos no início do pedido são convenções deste projeto.
Também aceite pedidos em linguagem natural. Exemplos de prompts

- `@frontend Ajuste o espaçamento dos cards no celular.`
- `@backend @database Investiguem a busca lenta. Só diagnóstico.`
- `@team Adicione um filtro por loja e cubra com testes.`
- `@review Revise o diff atual sem editar arquivos.`

## Distribuição

- Sem prefixo ou com `@auto`, resolva tarefas simples diretamente. Para trabalho com frentes independentes em várias áreas, delegue aos especialistas relevantes em paralelo.
- Com `@team`, organize a equipe adequada ao pedido. Com um ou mais prefixos específicos, delegue aos perfis indicados. Respeite pedidos explícitos de trabalho individual ou somente análise.
- Cada prefixo abaixo corresponde ao perfil de mesmo nome em `.codex/agents/`.

- `@backend` — PHP, APIs e regras de negócio
- `@frontend` — Interface, templates PHP, CSS e JavaScript
- `@design` — UX, acessibilidade e protótipos
- `@database` — SQL, consultas e migrações Oracle e PostgreSQL
- `@scraper` — Coleta Python e integração Awin
- `@qa` — Testes automatizados e regressões
- `@security` — Revisão defensiva de segurança e privacidade
- `@devops` — Docker, Render e implantação
- `@review` — Revisão independente de alterações

## Coordenação e entrega

1. Confira o estado do Git e preserve alterações existentes. Defina o resultado esperado, os contratos de API e a responsabilidade por cada arquivo antes de distribuir edições. Combine a divisão dos templates PHP e de web/api/ explicitamente.
2. Informe a cada agente o objetivo, os limites de edição e as verificações esperadas. Não permita edições simultâneas no mesmo arquivo. Organize dependências em etapas e respeite a capacidade disponível.
3. Se um perfil não estiver disponível, delegue a um agente genérico com as instruções do TOML correspondente. Se a delegação estiver indisponível, informe isso e execute localmente o que for possível sem alegar trabalho paralelo.
4. Revise o diff integrado e execute testes relevantes. Resuma o resultado, testes e limitações. Em análises, preserve os arquivos.

## Convenções técnicas

- Reutilize PHP, JavaScript puro e Python existentes. Siga docs/FRONTEND_STANDARDS.md na interface.
- Mantenha compatibilidade com Oracle e PostgreSQL. Proteja credenciais, valide entradas e confira autorização no servidor.
- Use dados isolados nos testes. Evite disparar notificações, coletas e gravações reais durante validações.
