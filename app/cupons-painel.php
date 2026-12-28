<?php
declare(strict_types=1);
if (!isset($cupons)) {
    echo '<p role="alert">Não foi possível carregar os cupons.</p>';
    return;
}
$esc = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$edicao = array_column($cupons, null, 'ID')[(int)($_GET['editar'] ?? 0)] ?? [];
$valor = static function ($campo, $padrao = '') use ($edicao) {
    $post = $_POST[$campo] ?? null;
    return is_string($post) ? $post : ($edicao[strtoupper($campo)] ?? $padrao);
};
$data = static fn($v) => str_replace(' ', 'T', substr($v, 0, 16));
$rota = '/painel?secao=cupons';
?>
<section class="painel-claro">
    <?php if (isset($_GET['salvo'])): ?><p role="status">Alteração salva.</p><?php endif; ?>
    <h2><?= $edicao ? 'Editar cupom' : 'Novo cupom' ?></h2>
    <?php if (isset($edicao['AWIN_ID'])): ?><p>Ao salvar, o cupom passa a ser manual. Informe o desconto e a categoria aplicável.</p><?php endif; ?>
    <p>Confira o código, as regras do programa e o horário de Manaus antes de salvar.
        Para a KaBuM!, use somente cupons enviados pela <a href="https://ui.awin.com/merchant-profile/17729">Awin</a>.</p>
    <form class="formulario-painel cupom-form" method="post">
        <input type="hidden" name="csrf" value="<?= $csrf ?>">
        <input type="hidden" name="id" value="<?= $esc($edicao['ID'] ?? '') ?>">
        <label>Loja<select name="loja_id" required>
            <?php foreach ($lojas as $l): ?><option value="<?= $esc($l['ID']) ?>" <?= $valor('loja_id') == $l['ID'] ? 'selected' : '' ?>><?= $esc($l['NOME']) ?></option><?php endforeach; ?>
        </select></label>
        <label>Código<input name="codigo" required maxlength="64" pattern="[A-Za-z0-9_\-]+" value="<?= $esc($valor('codigo')) ?>"></label>
        <label class="linha-cupom">Descrição<input name="descricao" required maxlength="160" value="<?= $esc($valor('descricao')) ?>"></label>
        <label>Tipo de desconto<select name="tipo_desconto"><option value="percentual">Percentual (%)</option>
            <option value="valor" <?= $valor('tipo_desconto') === 'valor' ? 'selected' : '' ?>>Valor fixo (R$)</option></select></label>
        <label>Desconto<input type="number" name="valor" min="0.01" step="0.01" required value="<?= $esc($valor('valor')) ?>"></label>
        <label>Categoria<select name="categoria"><option value="">Todas as categorias</option>
            <?php foreach ($categorias as $cat): ?><option value="<?= $esc($cat) ?>" <?= $valor('categoria') === $cat ? 'selected' : '' ?>><?= $esc(CATEGORIAS_CUPOM[$cat] ?? $cat) ?></option><?php endforeach; ?>
        </select></label>
        <label>Compra mínima (R$)<input type="number" name="preco_minimo" min="0" step="0.01" required value="<?= $esc($valor('preco_minimo', 0)) ?>"></label>
        <label>Início<input type="datetime-local" name="valido_de" required value="<?= $esc($valor('valido_de', $data($edicao['INICIO'] ?? agoraCupom()))) ?>"></label>
        <label>Fim da validade<input type="datetime-local" name="valido_ate" required value="<?= $esc($valor('valido_ate', $data($edicao['FIM'] ?? ''))) ?>"></label>
        <label class="linha-cupom">Condições e restrições<input name="condicoes" maxlength="500" required value="<?= $esc($valor('condicoes')) ?>"></label>
        <label class="linha-cupom">Link da loja ou da Awin<input name="url_destino" type="url" required maxlength="2000" value="<?= $esc($valor('url_destino')) ?>"></label>
        <label class="linha-cupom"><input type="checkbox" value="1" name="confirmado" required> Conferi o cupom e confirmo que o programa autorizou a divulgação.</label>
        <button class="home-botao"><?= $edicao && !$edicao['ATIVO'] ? 'Salvar e reativar' : 'Salvar cupom' ?></button>
        <?php if ($edicao): ?><a href="<?= $rota ?>">Cancelar edição</a><?php endif; ?>
    </form>
</section>
<h2>Cupons cadastrados (<?= count($cupons) ?>)</h2>
<?php foreach ($cupons as $c):
    $estado = match (true) {
        !$c['ATIVO'] => 'Desativado', $c['FIM'] <= agoraCupom() => 'Vencido',
        !($c['AWIN_DISPONIVEL'] ?? 1) => 'Retirado pela Awin',
        $c['INICIO'] > agoraCupom() => 'Agendado', default => 'Ativo'
    };
?>
<article class="painel-claro">
    <h3><?= $esc($c['LOJA'].' · '.$c['CODIGO']) ?> · <?= isset($c['AWIN_ID']) ? 'Awin' : 'Manual' ?></h3>
    <p><?= $esc($c['DESCRICAO']) ?></p>
    <p><?= $esc(implode(' · ', $c['ROTULOS']) ?: 'Oculto no site · Revisar categoria') ?></p>
    <?php if (isset($c['AWIN_ID'])): ?>
        <details><summary>Condições da Awin</summary><p><?= $esc($c['CONDICOES']) ?></p></details>
        <form method="post" class="filtros-cupons" action="<?= $rota ?>">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="id" value="<?= (int)$c['ID'] ?>">
            <label>Categoria do cupom <?= $esc($c['CODIGO']) ?>
                <select name="categoria">
                    <option value="">Automática</option>
                    <?php foreach (CATEGORIAS_CUPOM as $chave => $nome): ?>
                        <option value="<?= $chave ?>" <?= $c['CATEGORIA'] === $chave ? 'selected' : '' ?>><?= $nome ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button name="acao" value="classificar" class="botao-secundario">Salvar categoria</button>
        </form>
    <?php endif; ?>
    <p><?= $estado ?> · Até <?= $esc(date('d/m/Y H:i', strtotime($c['FIM']))) ?> (Manaus)</p>
    <p><?= (int)$c['COPIAS'] ?> <?= (int)$c['COPIAS'] === 1 ? 'cópia' : 'cópias' ?> · <?= (int)$c['ACESSOS'] ?> <?= (int)$c['ACESSOS'] === 1 ? 'acesso' : 'acessos' ?> à loja</p>
    <form class="acoes" method="post" action="<?= $rota ?>">
        <a class="acao-secundaria" href="<?= $rota ?>&amp;editar=<?= (int)$c['ID'] ?>">Editar</a>
        <?php if ($c['ATIVO']): ?>
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="id" value="<?= (int)$c['ID'] ?>">
            <button class="botao-secundario" name="acao" value="desativar">Desativar</button>
        <?php endif; ?>
    </form>
</article>
<?php endforeach; ?>
