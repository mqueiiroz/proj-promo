# Fontes de produtos da Sprint 14

Consulta em 24 de dezembro de 2026. A avaliação considera disponibilidade de dados, condições de uso e atribuição de vendas. Nenhuma loja nova teve acesso automático ativado.

## Decisões por loja

| Loja | Evidências oficiais | Decisão |
| --- | --- | --- |
| Pichau | Os [termos do site](https://www.pichau.com.br/termos-de-aceite) regulam compras e validade das ofertas. O [programa de afiliados](https://afiliados.pichau.com.br/) descreve aprovação e geração de links rastreados. Nessas páginas não foi possível confirmar um feed público ou autorização para republicar preços, imagens e histórico. | Prioridade pelo foco em hardware. Implementado o leitor de arquivos locais fornecidos com autorização. Sem coleta HTML, agendamento ou tag de afiliado. Antes da integração automática, obter o canal aprovado, a política de atualização e armazenamento, o formato e as regras de atribuição. |
| Amazon | A [documentação da Creators API](https://affiliate-program.amazon.com/creatorsapi/docs/en-us/onboarding/register-for-creators-api) condiciona o acesso ao cadastro no mercado correspondente. As [políticas do programa dos EUA](https://affiliate-program.amazon.com/help/operating/policies) restringem as fontes de preço e disponibilidade. | Adiar. Consultar também as [políticas do Programa de Associados brasileiro](https://associados.amazon.com.br/help/operating/policies) e confirmar com o programa o uso em comparador, a retenção de histórico, os alertas e a exibição exigida antes de integrar. |
| Mercado Livre | Existem [API de busca](https://developers.mercadolivre.com.br/pt_br/servicos-gerenciamento-de-contatos/itens-e-buscas), [termos do desenvolvedor](https://developers.mercadolivre.com.br/pt_br/termos-e-condicoes) e [programa de criadores](https://www.mercadolivre.com.br/l/perguntas-frequentes-para-criadores). Quantidade disponível pode ser referencial. | Adiar até confirmar acesso e finalidade permitida. Separar anúncio, vendedor, condição e variação para evitar comparar ofertas incompatíveis. Verificar ainda atribuição e retenção dos dados. |
| Terabyte | As [regras do programa de parceiros](https://www.terabyteshop.com.br/site/regras-programa-de-parceiros) descrevem links oficiais e indicam indisponibilidade de integração automática para catálogo, preços ou estoque. | Manter fora da coleta até a loja fornecer canal autorizado. |

O levantamento é documental. Não medimos estabilidade de páginas, volume de produtos ou diferenças reais de preço. A autorização para divulgar links não comprova permissão para coletar ou armazenar dados.

## Operação local da Pichau

Execute no repositório privado do coletor com o ambiente virtual e as dependências instalados. O contrato de arquivo abaixo é interno ao Radar Hardware. A amostra é sintética.

```powershell
python -m scraper.pichau --arquivo tests/fixtures/pichau.json
python -m pytest -q tests/test_pichau.py
```

Sem `--gravar`, o comando valida a entrada sem conectar ao banco. Para importar um arquivo autorizado, confira primeiro a configuração do banco e aplique as migrações da Sprint 14, incluindo a loja Pichau ativa. Substitua o caminho pelo arquivo autorizado.

```powershell
python -m scraper.pichau --arquivo caminho/lote-autorizado.json --gravar
```

O arquivo contém uma lista JSON UTF-8 não vazia. Cada item requer `codigo` único na loja, `nome`, `categoria` do catálogo, `disponivel` booleano e `url` HTTPS em www.pichau.com.br. Informe `preco` em reais como texto decimal com ponto, obrigatório em estoque. Os campos opcionais são `moeda` (BRL), `preco_original`, `imagem_url` em media.pichau.com.br, `ean`, `fabricante` e `mpn`. Os identificadores são textos para preservar zeros iniciais. O comparador decide se os dados permitem vínculo.

Os adaptadores `KabumAwin` e `Pichau` implementam `coletar`, `normalizar` e `gravar`. Para Pichau, use `scraper.pichau.importar(engine, dados, alertar=callback)` para receber também o aviso de falha. A CLI sinaliza erro pelo código de saída e pela saída de erro. O callback recebe o nome da loja e pode ser simulado. Em caso de falha com --gravar, a CLI utiliza o serviço de alerta operacional já configurado para enviar o aviso da Pichau.

Cada lote da Pichau é uma transação. Ausência de um produto no arquivo não implica esgotamento. Use `disponivel: false` para baixar estoque. Falha de validação ou persistência durante a importação preserva o lote anterior e, se o banco e a loja estiverem disponíveis, registra o evento em transação separada. Erros de abertura do arquivo ocorrem antes da conexão ao banco. Os links dos produtos vão diretamente à loja.
