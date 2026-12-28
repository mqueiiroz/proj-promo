<?php
declare(strict_types=1);
if (!isset($vinculos)) {
    echo '<p role="alert">Não foi possível consultar os vínculos.</p>';
    return;
}
$esc = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$campo = static fn($k) => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
$rota = '/painel?secao=vinculos';
$pagina = $vinculos['pagina'];
$lados = ['a'=>'A','b'=>'B'];
?>
<section class="painel-claro">
    <?php if (in_array($campo('resultado'), ['confirmar','desfazer'], true)): ?>
        <p role="status"><?= $campo('resultado') === 'confirmar' ? 'Vínculo confirmado.' : 'Vínculo desfeito.' ?></p>
    <?php endif; ?>
    <h2>Vincular ofertas de lojas diferentes</h2>
    <p>Selecione o mesmo modelo e capacidade. O vínculo permite comparar os preços sem unir os históricos.</p>
    <form method="get" action="/painel" class="formulario-painel cupom-form">
        <input type="hidden" name="secao" value="vinculos">
        <?php foreach ($lados as $lado=>$letra): ?>
            <label>Loja <?= $letra ?><select required name="loja_<?= $lado ?>">
                <option value="">Selecione uma loja</option>
                <?php foreach ($vinculos['lojas'] as $loja): ?>
                    <option value="<?= $esc($loja['ID']) ?>"<?= $campo('loja_'.$lado) === (string)$loja['ID'] ? ' selected' : '' ?>><?= $esc($loja['NOME']) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Nome ou código na loja <?= $letra ?><input type="search" maxlength="100" name="busca_<?= $lado ?>" value="<?= $esc($campo('busca_'.$lado)) ?>"></label>
        <?php endforeach; ?>
        <button class="home-botao">Buscar ofertas</button>
    </form>
    <?php if ($vinculos['buscas']): ?>
        <p>Até 30 resultados por loja. Refine a busca se necessário.</p>
        <form method="get" action="/painel" class="formulario-painel">
            <input type="hidden" name="secao" value="vinculos">
            <?php foreach ($lados as $lado=>$letra): ?>
                <label>Oferta <?= $letra ?><select required name="produto_<?= $lado ?>">
                    <option value=""><?= $vinculos['buscas'][$lado] ? 'Selecione um produto' : 'Nenhum produto encontrado' ?></option>
                    <?php foreach ($vinculos['buscas'][$lado] as $item): ?>
                        <option value="<?= $esc($item['ID']) ?>"><?= $esc($item['NOME'].' · '.$item['CODIGO_LOJA'].' · '.$item['CATEGORIA']) ?></option>
                    <?php endforeach; ?>
                </select></label>
            <?php endforeach; ?>
            <button class="home-botao">Ver prévia</button>
        </form>
    <?php elseif ($vinculos['par']): ?>
        <h3>Prévia do vínculo</h3>
        <form method="post" action="<?= $rota ?>" class="formulario-painel">
            <input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
            <?php foreach ($vinculos['par'] as $i=>$p): ?>
                <input type="hidden" name="produto_<?= $i ? 'b' : 'a' ?>" value="<?= $esc($p['ID']) ?>">
                <strong><?= $esc($p['LOJA'].' · '.$p['NOME']) ?></strong>
                <p>Código <?= $esc($p['CODIGO_LOJA']) ?> · <?= $esc($p['CATEGORIA']) ?> · <?= $p['PRECO_ATUAL'] === null ? 'Sem preço' : 'R$ '.number_format((float)$p['PRECO_ATUAL'], 2, ',', '.') ?></p>
                <p>Fabricante <?= $esc($p['FABRICANTE'] ?? '—') ?> · MPN <?= $esc($p['MPN'] ?? '—') ?> · EAN <?= $esc($p['EAN'] ?? '—') ?></p>
            <?php endforeach; ?>
            <button class="home-botao" name="acao" value="confirmar">Confirmar vínculo</button>
            <a class="acao-secundaria" href="<?= $rota ?>">Cancelar</a>
        </form>
    <?php endif; ?>
</section>
<section class="painel-claro">
    <h2>Vínculos manuais</h2>
    <?php if (!$vinculos['lista']): ?><p>Nenhum vínculo nesta página.</p><?php endif; ?>
    <?php foreach (array_slice($vinculos['lista'], 0, 20) as $v): ?>
        <form method="post" action="<?= $rota ?>" class="formulario-painel">
            <input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
            <?php foreach ($lados as $lado=>$letra): ?>
                <input type="hidden" name="produto_<?= $lado ?>" value="<?= $esc($v['PRODUTO_'.$letra]) ?>">
                <p><?= $esc($v['LOJA_'.$letra].' · '.$v['NOME_'.$letra].' (#'.$v['PRODUTO_'.$letra].')') ?></p>
            <?php endforeach; ?>
            <button class="botao-secundario" name="acao" value="desfazer">Desfazer vínculo</button>
        </form>
    <?php endforeach; ?>
    <?php if ($pagina > 1): ?><a href="<?= $rota ?>&amp;pagina=<?= $pagina-1 ?>">Anterior</a><?php endif; ?>
    <?php if (count($vinculos['lista']) > 20): ?><a href="<?= $rota ?>&amp;pagina=<?= $pagina+1 ?>">Próxima</a><?php endif; ?>
</section>
