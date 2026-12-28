# Radar Hardware

![Tamanho do repositório](https://img.shields.io/github/repo-size/mqueiiroz/proj-promo?style=for-the-badge)
![Quantidade de linguagens](https://img.shields.io/github/languages/count/mqueiiroz/proj-promo?style=for-the-badge)
![Forks](https://img.shields.io/github/forks/mqueiiroz/proj-promo?style=for-the-badge)
![Issues abertas](https://img.shields.io/github/issues/mqueiiroz/proj-promo?style=for-the-badge)
![Pull requests abertos](https://img.shields.io/github/issues-pr/mqueiiroz/proj-promo?style=for-the-badge)

<img src="web/compartilhar.png" alt="Capa do Radar Hardware">

> Acompanhe ofertas de hardware da KaBuM!, consulte o histórico de preços e salve seus produtos favoritos com um preço-alvo.

## Ajustes e melhorias

O Radar Hardware está em desenvolvimento. Confira o que já está disponível e o que falta integrar.

- [x] Coleta de ofertas da KaBuM! pela Awin
- [x] Catálogo responsivo com busca e filtros
- [x] Histórico de preços, favoritos e preços-alvo
- [x] Comparação de ofertas e painel administrativo
- [ ] Integração da Terabyte por uma fonte autorizada

## 💻 Pré-requisitos

- Git para baixar o projeto.
- PHP com `PDO_OCI` para Oracle XE ou `pdo_pgsql` para PostgreSQL.
- Node.js, `php-cgi` e PHP com `PDO_SQLITE` e Argon2id para executar a suíte completa de testes.

O ambiente local foi validado no Windows. A publicação na Render usa Docker com PHP e Apache no Linux.

## 🚀 Instalando o Radar Hardware

```bash
git clone https://github.com/mqueiiroz/proj-promo.git
cd proj-promo
```

Em um banco vazio, aplique o esquema correspondente. Para uma base antiga, confira se a visão de ofertas precisa da migração. [Oracle](docs/01_criar_tabelas.sql) · [PostgreSQL](docs/03_criar_tabelas_postgresql.sql) · [Migração da visão](docs/04_atualizar_view_promocoes.sql)

Crie um `.env` na raiz com `DB_HOST`, `DB_PORT`, `DB_USER` e `DB_PASSWORD`. Para Oracle, informe `DB_SERVICE_NAME`. Para PostgreSQL, informe `DB_DRIVER=postgresql` e `DB_NAME`.

## ☕ Usando o Radar Hardware

A partir da raiz do repositório, inicie o servidor PHP.

```bash
php -S 127.0.0.1:8080 -t web app/roteador.php
```

Abra **Ofertas** para buscar produtos e selecione o título de um card para ver o histórico. Sem login, os favoritos e preços-alvo ficam no navegador. Com login, ficam na conta e você pode receber alertas por e-mail após confirmar o endereço. [Abrir o site local](http://127.0.0.1:8080)

Para administrar o site, consulte o [guia do painel](docs/GUIA-DO-PAINEL.md).

Em **Montar PC**, escolha as peças da sua montagem por categoria. O rascunho fica no navegador e usuários conectados podem salvar uma montagem na conta. Compartilhe um link com preços atualizados ou baixe a cotação em PNG ou PDF. Para habilitar o montador, aplique a [migração PostgreSQL](docs/12_criar_montagens_postgresql.sql) ou a [migração Oracle](docs/13_criar_montagens_oracle.sql) no banco do site.

## Coleta e testes de integração

O coletor e suas dependências ficam no repositório privado `mqueiiroz/proj-promo-private`, usado pelo Cron Job da Render. Para executar os testes Python deste repositório, instale as dependências do `requirements.txt` do repositório privado, inclua a raiz desse checkout em `PYTHONPATH` e execute `python -m pytest` a partir da raiz do checkout público. Os testes de frontend podem ser executados com `node --test tests/frontend.test.cjs`.

O CT-03 usa PHP CGI com `pdo_pgsql` e cria um esquema descartável na base local `proj_promo`. Defina `CT01_POSTGRES_PASSWORD` para a conta local `postgres` e, se necessário, `CT01_POSTGRES_PORT`. Execute `python -m pytest -q tests/test_ct03.py`. O teste simula a resposta da Brevo e cobre a confirmação do e-mail, a queda, a coleta repetida e o cancelamento pelo link.

O CT-04 usa o mesmo ambiente. Execute `python -m pytest -q tests/test_ct04.py` para conferir as mudanças de preço e estoque no link público e a persistência na conta.

### Verificações antes de publicar

Execute também `php tests/cupons-hardware.php` e `php -d extension=pdo_sqlite tests/vinculos-painel.php`. O [workflow do site](.github/workflows/ci.yml) testa a interface, valida os fluxos no Chromium com `php-cli`, constrói a imagem, carrega os módulos PHP de cupons e vínculos e aplica duas vezes as migrações em um PostgreSQL descartável. As atualizações semanais de Actions e da imagem base Docker são acompanhadas pelo [Dependabot](.github/dependabot.yml). O Docker inclui a [visão de promoções](docs/04_atualizar_view_promocoes.sql). Em instalações manuais existentes, aplique essa atualização no Oracle ou PostgreSQL.

O workflow privado de integração testa o site com SQLite e PostgreSQL. Publique primeiro o workflow privado. Para integrar os repositórios, configure o segredo de Actions `RADAR_INTEGRACAO_TOKEN` no site, com permissão de leitura e escrita de Actions limitada ao coletor. Após um push em `main`, a CI do site solicita e aguarda o teste daquele commit. O resumo privado registra os dois commits. Sem esse segredo, a CI pública avisa que a integração está pendente. Nesse caso, execute o workflow privado manualmente com `site_sha` e confira seu resultado antes de publicar.

Consulte os [contratos da API](docs/API.md) e os [testes de navegador](tests/browser/README.md). Para medir uma página de 24 ofertas em banco local descartável, defina `CT01_POSTGRES_PORT` e `CT01_POSTGRES_PASSWORD` como nos testes e execute `python scripts/benchmark_catalogo.py`. A carga sintética chega a um milhão de preços e usa um esquema exclusivo revertido ao final.

### Operação da coleta Awin

Na primeira atualização, o coletor recupera itens antigos quando consegue confirmar a origem Awin. Duas versões completas distintas sem o código desativam o produto. Se mais de 10% da referência desaparecerem, o coletor atualiza os produtos recebidos e suspende as baixas por ausência. O último lote completo permanece como referência. Se a redução for definitiva, confira o escopo com o fornecedor antes de rever a referência. O painel mostra os totais, a duração e as datas do último lote completo e da última anomalia.

O código de saída 2 indica que o feed foi gravado, mas uma etapa posterior falhou. Confira os logs de alertas e cupons. Ao repetir a execução com a mesma versão, o coletor pula a gravação dos produtos e tenta novamente as etapas seguintes. Sem token de cupons, essa etapa fica desativada.

## 📫 Contribuindo para o Radar Hardware

1. Faça um fork do repositório.
2. Crie uma branch com `git switch -c feat/minha-contribuicao`.
3. Faça a alteração e rode `python -m pytest -q tests` no ambiente virtual e `node tests/frontend.test.cjs`.
4. Registre o commit e envie sua branch com `git push origin feat/minha-contribuicao`.
5. Abra um pull request com o resumo da alteração e dos testes.

Para mudanças na interface, veja os [padrões de front-end](docs/FRONTEND_STANDARDS.md) e as [referências de design](design/).

## 🤝 Colaboradores

<table>
  <tr>
    <td align="center">
      <a href="https://github.com/mqueiiroz">
        <img src="https://github.com/mqueiiroz.png" width="100" alt=""><br>
        <sub><b>Matheus (@mqueiiroz)</b></sub>
      </a>
    </td>
  </tr>
</table>

## 😄 Seja um dos contribuidores

Para participar, siga as [instruções de contribuição](#-contribuindo-para-o-radar-hardware) ou abra uma [issue](https://github.com/mqueiiroz/proj-promo/issues) para descrever uma melhoria.

## 📝 Licença

Copyright © 2026 Matheus (@mqueiiroz). Todos os direitos reservados. Consulte o arquivo [LICENSE](LICENSE) para os termos do código original do Radar Hardware. As licenças de terceiros acompanham a [fonte Inter](web/fonts/Inter-LICENSE.txt) e o [Chart.js](web/vendor/chart.LICENSE.md).

Estrutura baseada no [modelo de Iuri Silva](https://github.com/iuricode/readme-template/blob/main/repositorio/exemplo-01.md).
