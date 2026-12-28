<?php
declare(strict_types=1);
require __DIR__.'/../app/vinculos.php';

$base = ['CATEGORIA'=>'SSD', 'NOME'=>'Disco 1,5 TB'];
if (!conflitoIdentidades($base, ['NOME'=>'Disco 5 TB'] + $base)
    || conflitoIdentidades($base, ['NOME'=>'Disco 1.50 TB'] + $base)) {
    throw new RuntimeException('Capacidade fracionária incompatível.');
}
$legado = identidadeComparavel(['NOME'=>'EAN 4006381333931 UPC 4006381333931', 'MPN'=>'não informado'] + $base);
if ($legado['invalido'] || $legado['mpn'] !== '') throw new RuntimeException('Identificadores do catálogo legado.');

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec("CREATE TABLE LOJA(ID INTEGER PRIMARY KEY, NOME TEXT);
    INSERT INTO LOJA VALUES(1,'A'),(2,'B');
    CREATE TABLE PRODUTO(ID INTEGER PRIMARY KEY, LOJA_ID INTEGER, NOME TEXT, CATEGORIA TEXT,
        CODIGO_LOJA TEXT, PRECO_ATUAL REAL, EAN TEXT, FABRICANTE TEXT, MPN TEXT);
    INSERT INTO PRODUTO VALUES
        (2,1,'Disco 500 GB','SSD','x',100,NULL,NULL,NULL),
        (10,2,'Disco 500GB <teste>','SSD','y',120,NULL,NULL,NULL),
        (11,2,'Disco 250GB','SSD','z',110,NULL,NULL,NULL),
        (12,1,'Disco 500 GB','SSD','w',100,NULL,NULL,NULL),
        (13,2,'Disco 500 GB','HD','v',110,NULL,NULL,NULL);
    CREATE TABLE VINCULO_OFERTA(PRODUTO_A INTEGER, PRODUTO_B INTEGER, CHECK(PRODUTO_A<PRODUTO_B),
        PRIMARY KEY(PRODUTO_A,PRODUTO_B));");
$busca = consultarVinculos($db, ['loja_a'=>'1','loja_b'=>'2','busca_a'=>'x','busca_b'=>'teste']);
if (count($busca['buscas']['a']) !== 1 || count($busca['buscas']['b']) !== 1) throw new RuntimeException('Busca');
$dados = ['produto_a'=>'10','produto_b'=>'2','acao'=>'confirmar'];
$vinculos = consultarVinculos($db, $dados);
$csrf = 'teste';
ob_start();
require __DIR__.'/../app/vinculos-painel.php';
$html = ob_get_clean();
if (!str_contains($html, '&lt;teste&gt;') || !str_contains($html, 'Confirmar vínculo') || $vinculos['lista']) {
    throw new RuntimeException('Prévia inválida.');
}
alterarVinculo($db, $dados);
foreach (['2','10','11','12','13','99','9223372036854775808'] as $id) {
    try {
        alterarVinculo($db, ['produto_a'=>$id]+$dados);
        throw new RuntimeException('Par inválido ou repetido aceito.');
    } catch (InvalidArgumentException) {}
}
$lista = consultarVinculos($db, [])['lista'];
if (count($lista) !== 1 || $lista[0]['PRODUTO_A'] !== 2) throw new RuntimeException('Ordem ou duplicidade.');
$db->exec("UPDATE PRODUTO SET CATEGORIA='HD' WHERE ID=10");
alterarVinculo($db, ['acao'=>'desfazer']+$dados);
if (consultarVinculos($db, [])['lista']) throw new RuntimeException('Remoção.');
echo "Vínculos do painel OK\n";
