# API do catálogo, comparação e favoritos

Os exemplos usam caminhos relativos à raiz do Radar Hardware. Os endpoints públicos de produtos aceitam GET, sem sessão, e devolvem JSON UTF-8. Use IDs e valores monetários como strings. Os preços estão em reais, com ponto decimal quando há centavos. Datas seguem `AAAA-MM-DD HH:MM:SS` no horário de Manaus.

## Listagem

`GET /api/produtos.php?page=1&limit=24&categoria=RAM&busca=memoria&ordem=menor`

| Parâmetro | Contrato |
| --- | --- |
| `page` | Página de 1 até 1.000.000. O padrão é 1. |
| `limit` | De 1 a 100 itens. O padrão é 24 ou 4 com `home=1`. |
| `categoria` | GPU, SSD, RAM, CPU, FONTE, COOLER, WATER_COOLER, GABINETE, HD ou PLACA_MAE. |
| `loja` | Nome exato, até 60 caracteres. |
| `busca` | Trecho literal do título, até 300 caracteres. A busca ignora caixa e acentos comuns do português. |
| `faixa` | Preço máximo inclusivo, de 1 a 99999999.99, com até duas casas decimais. |
| `ordem` | `menor` ou `maior` para preço. Por padrão, maior desconto. Desempate por atualização e ID decrescentes. |
| `home` | Use `page=1&home=1` para os destaques e os três movimentos globais mais recentes. |

Informe `page` ou `limit` para ativar a paginação. Sem ambos, a API mantém a resposta antiga com toda a lista e `ultima_verificacao`. Em ambas as formas, cada item inclui os campos de produto descritos abaixo, `id` e `precos_recentes` com até 12 valores numéricos em ordem cronológica.

Exemplo paginado sem resultados

```json
{"produtos":[],"ultima_verificacao":null,"total":0,"quedas":0,"atualizacao":null,"lojas":[]}
```

- `total`, `quedas` e `atualizacao` consideram todas as ofertas filtradas. A última indica quando uma delas foi vista mais recentemente. `ultima_verificacao` é global.
- `lojas` aparece na primeira página normal e considera categoria, busca e faixa, sem restringir pela loja escolhida. Na home, `movimentos` contém nome, percentual de queda e data de cada movimento.
- Uma página além do fim retorna lista vazia e preserva as contagens. Ao alterar um filtro, cancele a requisição anterior e reinicie na página 1. O catálogo pode mudar entre páginas.

## Produto e comparação

`GET /api/produto.php?id=42&comparar=1`

Um ID é um inteiro positivo com até 38 dígitos, sem zeros iniciais, limitado à faixa do banco. A resposta inclui `produto` e `historico`, lista cronológica de objetos com `data` e `preco`. Produtos de lojas inativas são omitidos. Um produto sem estoque continua consultável.

| Grupo | Campos de produto |
| --- | --- |
| Identificação | `nome`, `loja`, `categoria`, `url_detalhes` |
| Valores | `preco`, `preco_original`, `preco_referencia`, `origem_referencia`, `desconto_pct` |
| Disponibilidade | `disponivel` booleano e `visto_em` |
| Destinos | `url`, `url_afiliado`, `imagem_url` |

Valores ausentes podem ser nulos. `desconto_pct` é inteiro quando disponível. A resposta também inclui `selo_preco` (objeto com `nivel`, `rotulo`, `janela_dias`, `media`, `economia_pct` e `amostras`, ou `null` quando não há pelo menos 3 registros nos últimos 30/90 dias ou quando o preço atual não está ao menos 5% abaixo da média da janela). Com `comparar=1`, `ofertas` traz uma oferta por loja ativa, em estoque, em ordem crescente de preço. Cada item contém `loja`, `preco`, `url`, `url_afiliado` e `visto_em`.

O comparador exige a mesma categoria e lojas diferentes. A correspondência automática usa EAN/GTIN válido ou o par fabricante e MPN. Produtos antigos podem fornecer os códigos por rótulos explícitos no título. Títulos iguais e códigos internos da loja, por si sós, não vinculam ofertas.

Um vínculo manual no painel vale nos dois sentidos e só para o par escolhido. Vincular A a B e B a C não vincula A a C. Conflitos de identificação, capacidade ou potência impedem a comparação, inclusive após uma atualização dos dados pelo coletor. A oferta de origem permanece na lista quando disponível, mesmo sem correspondência em outra loja.

## Favoritos

`GET /api/produto.php?ids=42,51,78` consulta de 1 a 30 IDs separados por vírgulas e retorna `{"produtos":[...]}`. Cada item inclui `id` e os campos de produto, sem histórico nem comparação. Os IDs ausentes são omitidos. Reconstrua a ordem pelo ID. Não combine `ids` e `id`. A consulta em lote usa `no-store`.

`GET /api/favoritos` retorna `{"autenticado":false}` para visitantes. Com sessão, devolve `autenticado`, `ids`, `csrf`, `alertas` e `email_confirmado`. Para salvar ou remover, envie POST de formulário para a mesma rota com sessão, `csrf`, `acao=salvar` ou `acao=remover` e um `produtos[]`. Para importar, use `acao=importar` com até 30 IDs. Não registre tokens nem respostas de conta em cache compartilhado.

## Falhas

Nas consultas de produtos, trate HTTP 400 (parâmetros inválidos), 404 (produto individual ausente), 405 (método incorreto), 429 (aguarde `Retry-After`) e 503 (serviço indisponível). As falhas de conta podem incluir 401, 403 e 409. Verifique o status HTTP antes de interpretar a resposta e ofereça nova tentativa sem perder os itens carregados.
