<?php
declare(strict_types=1);
require_once __DIR__.'/cupons-hardware.php';

function agoraCupom(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('America/Manaus')))->format('Y-m-d H:i:s');
}

function dataSqlCupom(PDO $db, string $campo): string
{
    return $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'oci'
        ? "TO_TIMESTAMP(:$campo, 'YYYY-MM-DD HH24:MI:SS')" : ":$campo";
}

function lojasCupom(PDO $db): array
{
    return $db->query('SELECT ID, NOME, URL_BASE FROM LOJA WHERE ATIVA = 1 ORDER BY NOME')->fetchAll();
}

function destinoCupomValido(string $url, array $loja): bool
{
    if (!filter_var($url, FILTER_VALIDATE_URL) || str_contains($url, '\\')) return false;
    $partes = parse_url($url);
    if (($partes['scheme'] ?? '') !== 'https' || isset($partes['user']) || isset($partes['port'])) return false;
    $host = strtolower($partes['host'] ?? '');
    $base = strtolower((string) parse_url($loja['URL_BASE'], PHP_URL_HOST));
    if ($host === $base || $host === preg_replace('/^www\./', '', $base)) return true;
    if ($base !== 'www.kabum.com.br' || $host !== 'www.awin1.com' || ($partes['path'] ?? '') !== '/cread.php') return false;
    parse_str($partes['query'] ?? '', $args);
    return ($args['awinmid'] ?? '') === '17729' && is_string($args['awinaffid'] ?? null)
        && preg_match('/^[1-9][0-9]*$/D', $args['awinaffid'])
        && is_string($args['ued'] ?? null) && str_starts_with($args['ued'], 'https://www.kabum.com.br/')
        && !str_contains($args['ued'], '\\');
}

function disponibilidadeCupom(PDO $db): string
{
    return $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' ? ' AND c.AWIN_DISPONIVEL=1' : '';
}

function listarCupons(PDO $db, bool $painel = false, ?string $produto = null): array
{
    $sql = "SELECT c.ID, c.LOJA_ID, l.NOME AS LOJA, c.CODIGO, c.DESCRICAO, c.TIPO_DESCONTO,
        c.VALOR, c.CONDICOES, c.CATEGORIA, c.PRECO_MINIMO, c.ATIVO, c.URL_DESTINO,
        TO_CHAR(c.VALIDO_DE, 'YYYY-MM-DD HH24:MI:SS') AS INICIO,
        TO_CHAR(c.VALIDO_ATE, 'YYYY-MM-DD HH24:MI:SS') AS FIM,
        TO_CHAR(c.ULTIMA_CONFERENCIA_EM, 'YYYY-MM-DD HH24:MI:SS') AS CONFERENCIA";
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') $sql .= ', c.AWIN_ID, c.AWIN_DISPONIVEL';
    if ($painel) {
        $sql .= ", (SELECT COUNT(*) FROM CLIQUE_CUPOM k WHERE k.CUPOM_ID=c.ID AND k.TIPO='copiar') AS COPIAS,
                   (SELECT COUNT(*) FROM CLIQUE_CUPOM k WHERE k.CUPOM_ID=c.ID AND k.TIPO='loja') AS ACESSOS";
    }
    $sql .= ' FROM CUPOM c JOIN LOJA l ON l.ID=c.LOJA_ID';
    $params = [];
    if (!$painel) {
        $sql .= ' WHERE l.ATIVA=1 AND c.ATIVO=1 AND c.VALIDO_DE <= '.dataSqlCupom($db,'inicio')
            .' AND c.VALIDO_ATE > '.dataSqlCupom($db,'fim');
        $sql .= disponibilidadeCupom($db);
        $params['inicio'] = $params['fim'] = agoraCupom();
        if ($produto !== null) {
            $busca = $db->prepare('SELECT LOJA_ID, CODIGO_LOJA, NOME, CATEGORIA, PRECO_ATUAL FROM PRODUTO
                WHERE ID=CAST(:produto AS DECIMAL(38,0)) AND DISPONIVEL=1 AND PRECO_ATUAL > 0');
            $busca->execute(['produto'=>$produto]);
            $item = $busca->fetch();
            if (!$item) return [];
            $sql .= ' AND c.LOJA_ID=:loja';
            $params['loja'] = $item['LOJA_ID'];
        }
    }
    $consulta = $db->prepare($sql.' ORDER BY l.NOME, c.VALIDO_ATE, c.ID');
    $consulta->execute($params);
    $lista = [];
    foreach ($consulta as $linha) {
        $cupom = classificarCupom($linha);
        if (!$painel) {
            if (!$cupom['CATEGORIAS']) continue;
            if (isset($item)) {
                if (!cupomParaProduto($cupom, $item)) continue;
                $cupom['ESTIMATIVA'] = estimarCupom($cupom, (float)$item['PRECO_ATUAL']);
            }
            unset($cupom['AWIN_ID'], $cupom['AWIN_DISPONIVEL']);
        }
        $lista[] = $cupom;
    }
    return $lista;
}

function salvarCupom(PDO $db, array $dados, array $lojas, array $categorias): void
{
    $campo = static fn($nome) => is_string($dados[$nome] ?? null) ? trim($dados[$nome]) : '';
    $id = $campo('id');
    if ($campo('acao') === 'classificar') {
        $cat = $campo('categoria');
        if (!preg_match('/^[1-9]\d{0,17}$/D', $id) || ($cat !== '' && !isset(CATEGORIAS_CUPOM[$cat]))
            || $db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'pgsql') {
            throw new InvalidArgumentException('Classificação inválida.');
        }
        $db->prepare('UPDATE CUPOM SET CATEGORIA=:cat WHERE ID=:id AND AWIN_ID IS NOT NULL')
            ->execute(['cat'=>$cat ?: null, 'id'=>$id]);
        return;
    }
    if ($id !== '' && !preg_match('/^[1-9]\d{0,17}$/D', $id)) throw new InvalidArgumentException('Cupom inválido.');
    if ($campo('acao') === 'desativar' && $id !== '') {
        $db->prepare('UPDATE CUPOM SET ATIVO=0 WHERE ID=:id')->execute(['id'=>$id]);
        return;
    }
    $loja = array_column($lojas, null, 'ID')[$campo('loja_id')] ?? null;
    if (!$loja || !destinoCupomValido($campo('url_destino'), $loja) || strlen($campo('url_destino')) > 2000) {
        throw new InvalidArgumentException('Informe um link HTTPS da loja ou um link Awin da KaBuM! com destino válido.');
    }
    if ($campo('confirmado') !== '1') throw new InvalidArgumentException('Confirme a autorização e a conferência do cupom.');
    $categoria = $campo('categoria');
    if ($categoria !== '' && !in_array($categoria, $categorias, true)) throw new InvalidArgumentException('Categoria inválida.');
    if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $campo('codigo'))
        || !preg_match('/^.{1,160}$/usD', $campo('descricao')) || !preg_match('/^.{1,500}$/usD', $campo('condicoes'))) {
        throw new InvalidArgumentException('Confira o código, a descrição e as condições.');
    }
    $tipo = $campo('tipo_desconto');
    $valor = str_replace(',', '.', $campo('valor'));
    $minimo = str_replace(',', '.', $campo('preco_minimo'));
    $decimal = '/^\d{1,8}(\.\d{1,2})?$/D';
    if (!in_array($tipo, ['percentual','valor'], true) || !preg_match($decimal, $valor) || (float)$valor <= 0
        || ($tipo === 'percentual' && (float)$valor > 100) || !preg_match($decimal, $minimo)) {
        throw new InvalidArgumentException('Confira o desconto e o valor mínimo.');
    }
    $params = ['loja_id'=>$loja['ID'], 'codigo'=>$campo('codigo'), 'descricao'=>$campo('descricao'),
        'tipo_desconto'=>$tipo, 'valor'=>$valor, 'condicoes'=>$campo('condicoes'), 'categoria'=>$categoria ?: null,
        'preco_minimo'=>$minimo, 'url_destino'=>$campo('url_destino'), 'ativo'=>1];
    $expressoes = [];
    foreach ($params as $nome => $_) $expressoes[$nome] = ':'.$nome;
    foreach (['valido_de','valido_ate'] as $nome) {
        $data = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $campo($nome), new DateTimeZone('America/Manaus'));
        if (!$data || $data->format('Y-m-d\TH:i') !== $campo($nome)) throw new InvalidArgumentException('Data inválida.');
        $params[$nome] = $data->format('Y-m-d H:i:s');
        $expressoes[$nome] = dataSqlCupom($db, $nome);
    }
    if ($params['valido_ate'] <= max($params['valido_de'], agoraCupom())) {
        throw new InvalidArgumentException('O fim da validade deve ser futuro e posterior ao início.');
    }
    $params['ultima_conferencia_em'] = agoraCupom();
    $expressoes['ultima_conferencia_em'] = dataSqlCupom($db, 'ultima_conferencia_em');
    if ($id === '') {
        $sql = 'INSERT INTO CUPOM ('.implode(',', array_keys($expressoes)).') VALUES ('.implode(',', $expressoes).')';
    } else {
        $sets = [];
        foreach ($expressoes as $coluna => $expr) $sets[] = "$coluna=$expr";
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql') $sets[] = 'AWIN_ID=NULL, AWIN_DISPONIVEL=1';
        $sql = 'UPDATE CUPOM SET '.implode(',', $sets).' WHERE ID=:id';
        $params['id'] = $id;
    }
    try {
        $db->prepare($sql)->execute($params);
    } catch (PDOException $erro) {
        if (in_array((string)$erro->getCode(), ['23505','23000'], true)) {
            throw new InvalidArgumentException('Confira se o código já existe nessa loja.');
        }
        throw $erro;
    }
}
