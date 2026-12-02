# Radar Hardware

![Tamanho do repositório](https://img.shields.io/github/repo-size/mqueiiroz/proj-promo?style=for-the-badge)
![Quantidade de linguagens](https://img.shields.io/github/languages/count/mqueiiroz/proj-promo?style=for-the-badge)
![Forks](https://img.shields.io/github/forks/mqueiiroz/proj-promo?style=for-the-badge)
![Issues abertas](https://img.shields.io/github/issues/mqueiiroz/proj-promo?style=for-the-badge)
![Pull requests abertos](https://img.shields.io/github/issues-pr/mqueiiroz/proj-promo?style=for-the-badge)

<img src="web/compartilhar.png" alt="Radar Hardware, ofertas e histórico de preços de hardware">

> O Radar Hardware reúne ofertas da KaBuM! pelo feed da Awin. Consulte o histórico de preços, filtre o catálogo e salve produtos com um preço-alvo no navegador.

## Ajustes e melhorias

- [x] Importar as ofertas da KaBuM! e registrar mudanças de preço e estoque.
- [x] Exibir busca, filtros, histórico e favoritos em uma interface responsiva.
- [x] Comparar preços quando houver ofertas em mais de uma loja.
- [x] Acompanhar a coleta e as métricas de visita no painel administrativo.
- [ ] Integrar a Terabyte após definir uma fonte autorizada de dados.

## 💻 Pré-requisitos

- Python e as dependências listadas em [requirements.txt](requirements.txt).
- PHP com PDO e o driver do banco escolhido. O ambiente local usa Oracle XE por padrão, com `PDO_OCI`. Para PostgreSQL, habilite `pdo_pgsql`.
- Node.js para executar os testes de interface. O CT-01 também usa `php-cgi`, `PDO_SQLITE` e suporte a Argon2id no PHP.
- Git para clonar o repositório. O fluxo local foi validado no Windows. Na Render, o serviço usa Docker com PHP e Apache no Linux.

## 🚀 Instalando o Radar Hardware

**Linux e macOS**

```bash
git clone https://github.com/mqueiiroz/proj-promo.git
cd proj-promo
python3 -m venv .venv
source .venv/bin/activate
python -m pip install -r requirements.txt
```

**Windows**

```powershell
git clone https://github.com/mqueiiroz/proj-promo.git
cd proj-promo
python -m venv .venv
.\.venv\Scripts\python.exe -m pip install -r requirements.txt
```

Em um banco vazio, aplique o [esquema Oracle](docs/01_criar_tabelas.sql) ou o [esquema PostgreSQL](docs/03_criar_tabelas_postgresql.sql). Para um banco existente que ainda usa a visão antiga de ofertas, consulte a [migração da visão](docs/04_atualizar_view_promocoes.sql).

Na raiz do projeto, crie um `.env` com `DB_HOST`, `DB_PORT`, `DB_USER` e `DB_PASSWORD`. Use também `DB_SERVICE_NAME` para Oracle ou `DB_DRIVER=postgresql` e `DB_NAME` para PostgreSQL. O PHP e a coleta leem essas configurações. Mantenha as credenciais fora do Git.

## ☕ Usando o Radar Hardware

A partir da raiz do repositório, inicie o servidor PHP.

```bash
php -S 127.0.0.1:8080 -t web app/roteador.php
```

Abra [127.0.0.1:8080](http://127.0.0.1:8080) e entre em **Ofertas** para buscar produtos. Abra o título de um card para consultar os preços registrados. Em **Favoritos**, você pode gerenciar os produtos e preços-alvo salvos neste navegador.

No Windows, crie uma conta administrativa com `.\scripts\criar_admin.ps1 -Email "admin@exemplo.com"`. Use [o login local](http://127.0.0.1:8080/login) para acessar o painel. Consulte o [guia do painel](docs/GUIA-DO-PAINEL.md) para conhecer suas seções.

<details>
<summary>Coleta, alertas e publicação</summary>

- Para validar um CSV ou CSV.gz sem gravar no banco, execute `python -m scraper.awin --arquivo CAMINHO` no ambiente virtual. Para conferir o download, configure `AWIN_FEED_URL` no ambiente do processo e use `python -m scraper.awin --sem-gravar`.
- Na Render, use o [Dockerfile](Dockerfile) da raiz para o site na porta `10000`, com o PostgreSQL na mesma região. Configure as variáveis `DB_*` com o endereço interno do banco. O contêiner aplica a [migração de métricas diárias](docs/05_criar_metricas_diarias.sql) na inicialização.
- Use um Cron Job Python com `pip install -r requirements.txt` na etapa de build e `python -m scraper.awin` a cada 30 minutos (`*/30 * * * *`). O importador exige PostgreSQL e permissão para criar `estado_feed_awin` na primeira carga. Um feed idêntico ao anterior pula a regravação dos produtos.
- Para receber avisos, configure `RESEND_API_KEY`, `ALERTA_COLETA_DE` e `ALERTA_COLETA_PARA` no Cron Job da Awin. `python -m scraper.awin --testar-alerta` envia um e-mail de teste sem consultar a Awin ou o banco.
- O [backup PostgreSQL](deploy/backup/) usa um Cron Job Docker separado com raiz `deploy/backup` e horário `0 4 * * *` (meia-noite em Manaus). Configure as variáveis `DB_*`, `AWS_REGION`, `S3_BUCKET_NAME`, `AWS_ACCESS_KEY_ID` e `AWS_SECRET_ACCESS_KEY`. Use um bucket privado e restrinja a credencial a `s3:PutObject` no prefixo `postgresql/proj-promo/`. Valide o backup restaurando uma cópia com `pg_restore` em um banco de teste separado.

</details>

<details>
<summary>Coleta local da KaBuM!</summary>

Use `python -m scraper.coletar --help` para consultar a coleta individual e por categoria. No Windows, `.\scripts\preparar_agendamento.ps1` gera o XML da tarefa de coleta local desabilitada. O comando `python -m scraper.agendado` executa coleta e gravação reais.

</details>

## 📫 Contribuindo para o Radar Hardware

1. Faça um fork e crie uma branch com `git switch -c feat/minha-contribuicao`.
2. Consulte os [padrões de front-end](docs/FRONTEND_STANDARDS.md) e as [referências de design](design/) ao alterar a interface.
3. Rode os testes no ambiente virtual.

   ```bash
   python -m pytest -q tests
   node tests/frontend.test.cjs
   ```

   No Windows, use `.\.venv\Scripts\python.exe -m pytest -q tests` caso o ambiente virtual esteja desativado.

4. Envie sua branch ao fork e abra um pull request com o resumo da mudança e das verificações realizadas.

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

Este repositório ainda não possui um arquivo de licença para o projeto. As licenças de terceiros acompanham a [fonte Inter](web/fonts/Inter-LICENSE.txt) e o [Chart.js](web/vendor/chart.LICENSE.md).

Estrutura baseada no [modelo de Iuri Silva](https://github.com/iuricode/readme-template/blob/main/repositorio/exemplo-01.md).
