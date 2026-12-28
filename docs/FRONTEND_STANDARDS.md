# Padrões de front-end do Radar Hardware

O front-end usa PHP para as páginas e o layout, JavaScript nativo para as interações e Chart.js para o histórico. Preserve a identidade Tech & Economy e consulte as pranchas em `design/00-foundations` e `design/01-components` antes de criar uma variante visual.

## Base visual do MVP 3 (S9-2)

Use a [Inter variável hospedada no site](../web/fonts/InterVariable.woff2), em WOFF2, com `font-display: swap` e a pilha `Inter, system-ui, sans-serif`. A escala usa dois pesos, 400 e 700. Preços usam `font-variant-numeric: tabular-nums` para alinhar os dígitos nas comparações.

| Token | Uso | Tamanho | Peso | Entrelinha |
|---|---|---|---|---|
| `--texto-auxiliar` | Metadados e texto de apoio | `0.875rem` | 400 | 1,5 |
| `--texto-corpo` | Corpo e controles | `1rem` | 400 | 1,5 |
| `--titulo-card` | Título de card | `1.125rem` | 700 | 1,35 |
| `--titulo-secao` | Título de seção | `clamp(1.5rem, 3vw, 2rem)` | 700 | 1,2 |
| `--titulo-pagina` | Título principal | `clamp(2rem, 5vw, 3rem)` | 700 | 1,1 |
| `--texto-preco` | Preço atual | `clamp(1.25rem, 2.5vw, 1.75rem)` | 700 | 1,2 |

Use uma grade de espaçamento de `0.25rem` com passos de 4, 8, 12, 16, 24, 32 e 48 px na configuração padrão. Use 8 px entre elementos relacionados, 16 px no interior de cards e 24 ou 32 px entre seções.

O tema escuro é o padrão. O tema claro usa os mesmos tokens semânticos.

| Token | Uso | Escuro | Claro |
|---|---|---|---|
| `--fundo` | Fundo da página | `#0B1120` | `#F8FAFC` |
| `--superficie` | Cards e painéis | `#151E2E` | `#FFFFFF` |
| `--texto` | Texto principal | `#F8FAFC` | `#0F172A` |
| `--texto-suave` | Texto secundário | `#94A3B8` | `#475569` |
| `--acento` | Preço, link e fundo da ação primária | `#22C55E` | `#15803D` |
| `--acento-hover` | Fundo da ação primária em hover | `#16A34A` | `#166534` |
| `--sobre-acento` | Texto da ação primária | `#07150E` | `#FFFFFF` |
| `--perigo` | Texto e ícone de erro | `#F87171` | `#B91C1C` |
| `--borda` | Separador decorativo | `#263244` | `#CBD5E1` |
| `--borda-controle` | Contorno de campos | `#64748B` | `#64748B` |
| `--foco` | Anel de foco com afastamento | `#22C55E` | `#15803D` |

| Combinação verificada | Escuro | Claro |
|---|---:|---:|
| Texto principal sobre fundo ou superfície, menor razão | 15,97:1 | 17,06:1 |
| Texto secundário sobre fundo ou superfície, menor razão | 6,52:1 | 7,24:1 |
| Acento e foco sobre fundo ou superfície, menor razão | 7,33:1 | 4,79:1 |
| Erro sobre fundo ou superfície, menor razão | 6,04:1 | 6,18:1 |
| Texto da ação sobre fundo normal ou hover, menor razão | 5,68:1 | 5,02:1 |
| Contorno de campo sobre fundo ou superfície, menor razão | 3,51:1 | 4,55:1 |

Os pares de texto especificados passam o mínimo AA de 4,5:1, e os contornos e anéis de foco passam o mínimo de 3:1 nas superfícies indicadas. Expresse desconto, disponibilidade e alerta também em texto. Use a S9-3 para demonstrar esses tokens no protótipo e a Sprint 10 para aplicá-los às páginas.

## Protótipo e componentes do MVP 3 (S9-3)

Abra o [protótipo navegável](../design/05-prototype/s9-3.html) no navegador. O percurso vai de **Ofertas** ao detalhe do SSD, depois a **Favoritos** e ao alerta de demonstração. **Conta** simula o acesso por e-mail. O seletor **Estado da listagem** permite revisar cada estado nos dois temas. Os preços são fictícios, e as interações duram até recarregar a página.

| Componente ou estado | Aplicação |
|---|---|
| Card de oferta | Exibe categoria ou desconto, título, loja, disponibilidade e preço. Use `--superficie`, borda decorativa, raio de 16 px e padding de 16 px. |
| Botão primário | Use `--acento` com `--sobre-acento`, peso 700 e `--acento-hover` ao passar o ponteiro. |
| Botão secundário | Use superfície neutra e `--borda-controle`. Botões e campos têm altura mínima de 44 px e raio de 8 px. |
| Chip | Use texto auxiliar para categoria ou estado. Escreva o desconto ou a condição por extenso. |
| Carregamento | Reserve espaço para a resposta e anuncie o carregamento com `role="status"`. Deixe o esqueleto visual fora da árvore de acessibilidade. |
| Vazio | Informe o que está vazio. Quando houver uma ação relacionada, como explorar ofertas para adicionar favoritos, apresente-a junto da mensagem. |
| Erro | Use `--perigo`, mensagem textual com `role="alert"` e ação de recuperação. Depois de fechar o estado de erro, devolva o foco a um controle visível. |

## Layout e responsividade

- Escreva a base para celular. Use `48rem` para mudanças de composição no tablet e `64rem` quando houver espaço para navegação e filtros laterais. As larguras de 320, 375, 390, 768, 1024, 1366, 1440, 1920 e 2560 px são referências de validação.
- Use `.home-largura`, `--margem-layout` e `--espaco-grade` para alinhar o cabeçalho, o conteúdo e o rodapé. Amplie ou reduza espaços com `clamp()` e distribua o conteúdo com Grid ou Flexbox.
- Use a grade `.produtos` e o card de `criarCard`. A grade calcula a quantidade de colunas pela largura disponível. O mínimo é de `16rem` no celular quando couber e fica entre `14.5rem` e `18rem` nas telas maiores. Reserve proporção de imagem e mantenha o preço imediatamente legível.
- Empilhe filtros e barras laterais quando necessário. Mantenha a ordem de navegação do teclado compatível com a ordem visual. Use `min-width: 0` nos filhos das grades e deixe textos longos quebrarem.
- Apresente comparações curtas em linhas que se reorganizam no celular. Quando uma tabela exigir rolagem própria, coloque-a em uma região com nome e acesso pelo teclado. Preserve cabeçalhos de linha e de coluna.

## Acessibilidade

- Use `header`, `nav`, `main` e `footer`, um `h1` que identifica a página e títulos de seção coerentes. Preserve o link “Pular para o conteúdo”.
- Prefira controles nativos, rótulos visíveis associados aos campos e estados de foco de alto contraste. Os principais controles têm área de toque de 44 px. Nomeie ações de ícone e use ARIA apenas para suprir uma informação que o HTML não oferece.
- Em diálogos, identifique o título, mantenha o foco no diálogo enquanto aberto e devolva-o ao acionador ao fechar. Verifique `Esc`, `Tab`, `Shift+Tab`, teclado móvel e telas com altura reduzida.
- Use `role="status"` para atualizações e `role="alert"` para falhas que precisam ser anunciadas. Ofereça uma próxima ação clara e cuide do foco ao substituir controles.
- Combine cor com texto, percentual ou símbolo em descontos, disponibilidade e estados. Inclua um resumo textual e uma tabela no histórico. Respeite `prefers-reduced-motion` e verifique contraste de 4,5:1 para texto normal e 3:1 para texto grande, estados e informações visuais essenciais. [WCAG 2.2](https://www.w3.org/TR/WCAG22/)

## Imagens e desempenho

- Reserve proporção ou dimensões da imagem. Use `object-fit: contain` para fotos de produtos. Descreva imagens que carregam informação própria e use `alt=""` quando a imagem repete a informação do título adjacente.
- Use lazy loading nas listagens, decodificação assíncrona e prioridade alta apenas para uma imagem crítica. Preserve o SVG de fallback quando a URL estiver ausente, fora da lista permitida ou falhar.
- Em imagens próprias, prefira WebP ou AVIF quando houver ganho medido e use `srcset` e `sizes` quando houver variantes reais. Para imagens das lojas, use somente URLs e formatos fornecidos pela integração. Preserve a origem autorizada e a estratégia de cache existente.
- Peça 24 ofertas por página no catálogo e quatro no destaque da página inicial. A API aplica busca, filtros e ordenação antes da paginação e informa o total. Aguarde 180 ms após a digitação, cancele buscas superadas e ignore chamadas simultâneas para a mesma URL.
- Reserve espaço enquanto os dados carregam e ofereça nova tentativa após falha. Aproveite o cache HTTP já definido pela API. Mantenha a Inter variável local com `font-display: swap` e reutilize os SVGs da marca.
- Carregue Chart.js apenas quando houver dados de histórico para desenhar. Preserve a tabela completa, incluindo quando a biblioteca falhar. Reduza a quantidade de marcadores visuais em séries densas.

## Checklist de revisão

- [ ] Conferir as nove resoluções, além de zoom, texto longo e estados de carregamento, erro e lista vazia.
- [ ] Verificar menus, filtros, cards, modais, gráficos e tabelas sem rolagem horizontal da página.
- [ ] Percorrer o fluxo com teclado, conferir foco, nomes acessíveis, contraste, mensagens anunciadas e movimento reduzido.
- [ ] Conferir imagens reais, fallback, cache, requisições, tamanho dos recursos e erros de console.
- [ ] Executar `node tests/frontend.test.cjs`, `python -m pytest -q tests`, `node --check` nos scripts alterados e `php -l` nos arquivos PHP.
- [ ] Medir Lighthouse com configuração reproduzível, quando disponível. Registrar LCP, INP e CLS como métricas observadas ou pendentes, e comparar a mesma rota, conjunto de dados e condições de rede.
