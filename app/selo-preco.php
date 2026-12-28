<?php
declare(strict_types=1);

/**
 * Calcula o selo "Bom preço" comparando o preço atual com a média
 * dos preços registrados nos últimos 30 dias (ou 90 dias se houver
 * menos de 3 registros na janela de 30 dias).
 */
function calcularSeloPreco(array $produto, array $historico, ?DateTimeImmutable $agora = null): ?array
{
    if (!($produto['disponivel'] ?? false) || !isset($produto['preco'])) {
        return null;
    }
    $precoAtual = (float) $produto['preco'];
    if (!is_finite($precoAtual) || $precoAtual <= 0 || count($historico) < 3) {
        return null;
    }

    $fuso = new DateTimeZone('America/Manaus');
    $referencia = $agora ?? new DateTimeImmutable('now', $fuso);

    foreach ([30, 90] as $dias) {
        $limite = $referencia->modify("-{$dias} days");
        $valores = [];
        foreach ($historico as $registro) {
            $dataTexto = $registro['data'] ?? null;
            $precoTexto = $registro['preco'] ?? null;
            if (!is_string($dataTexto) || $precoTexto === null) {
                continue;
            }
            $data = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $dataTexto, $fuso);
            $valor = (float) $precoTexto;
            if ($data === false || $data < $limite || $data > $referencia || !is_finite($valor) || $valor <= 0) {
                continue;
            }
            $valores[] = $valor;
        }
        if (count($valores) < 3) {
            continue;
        }
        $media = array_sum($valores) / count($valores);
        if ($media <= 0) {
            continue;
        }
        // Exige queda mínima de 5% abaixo da média da janela para evitar falsos positivos.
        if ($precoAtual > $media * 0.95) {
            return null;
        }
        $economiaPct = (int) round((1 - ($precoAtual / $media)) * 100);
        if ($economiaPct < 5) {
            return null;
        }
        return [
            'nivel' => 'bom_preco',
            'rotulo' => 'Bom preço',
            'janela_dias' => $dias,
            'media' => number_format($media, 2, '.', ''),
            'economia_pct' => $economiaPct,
            'amostras' => count($valores),
        ];
    }

    return null;
}
