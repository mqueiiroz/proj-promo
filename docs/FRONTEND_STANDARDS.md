# Padrões de front-end do Radar Hardware

O front-end usa PHP para as páginas e o layout, JavaScript nativo para as interações e Chart.js para o histórico. Preserve a identidade Tech & Economy e consulte as pranchas em `design/00-foundations` e `design/01-components` antes de criar uma variante visual.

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
- Renderize a listagem em lotes de 24 e filtre o conjunto retornado pela API. Mantenha as opções de busca e ordenação coerentes com o total. Aplique debounce de 180 ms na digitação, cancele buscas de categoria superadas e ignore chamadas simultâneas para a mesma categoria.
- Reserve espaço enquanto os dados carregam e ofereça nova tentativa após falha. Aproveite o cache HTTP já definido pela API. Mantenha a Inter variável local com `font-display: swap` e reutilize os SVGs da marca.
- Carregue Chart.js apenas quando houver dados de histórico para desenhar. Preserve a tabela completa, incluindo quando a biblioteca falhar. Reduza a quantidade de marcadores visuais em séries densas.

## Checklist de revisão

- [ ] Conferir as nove resoluções, além de zoom, texto longo e estados de carregamento, erro e lista vazia.
- [ ] Verificar menus, filtros, cards, modais, gráficos e tabelas sem rolagem horizontal da página.
- [ ] Percorrer o fluxo com teclado, conferir foco, nomes acessíveis, contraste, mensagens anunciadas e movimento reduzido.
- [ ] Conferir imagens reais, fallback, cache, requisições, tamanho dos recursos e erros de console.
- [ ] Executar `node tests/frontend.test.cjs`, `python -m pytest -q tests`, `node --check` nos scripts alterados e `php -l` nos arquivos PHP.
- [ ] Medir Lighthouse com configuração reproduzível, quando disponível. Registrar LCP, INP e CLS como métricas observadas ou pendentes, e comparar a mesma rota, conjunto de dados e condições de rede.
