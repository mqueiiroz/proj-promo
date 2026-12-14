<?php
declare(strict_types=1);

const HASH_LOGIN_INEXISTENTE = '$argon2id$v=19$m=65536,t=4,p=1$ZWU1R2o5VFN3VGpoUmpqaQ$sqbx5LPeKspj+3kXBmZYFWRHTytSgrxwkeVxviKTOSg';
const COOKIE_CONTA = 'promo_painel';
const INATIVIDADE_SESSAO_SEGUNDOS = 1800;

function iniciarSessaoPainel(): void
{
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string) INATIVIDADE_SESSAO_SEGUNDOS);
    session_name(COOKIE_CONTA);
    session_cache_limiter('');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => getenv('RENDER') === 'true' || in_array($_SERVER['HTTPS'] ?? '', ['on', '1'], true),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    if (!session_start()) {
        throw new RuntimeException('Sessão indisponível.');
    }
    if (!isset($_SESSION['usuario_id'])) {
        return;
    }
    $agora = time();
    if (($_SESSION['ultima_atividade'] ?? 0) < $agora - INATIVIDADE_SESSAO_SEGUNDOS) {
        $_SESSION = [];
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Sessão indisponível.');
        }
        return;
    }
    $_SESSION['ultima_atividade'] = $agora;
}

function sessaoAtivaNaNavegacao(?PDO $banco = null): bool
{
    header('Vary: Cookie', false);
    $cookie = $_COOKIE[COOKIE_CONTA] ?? null;
    if (!is_string($cookie) || $cookie === '') {
        return false;
    }
    require_once __DIR__ . '/banco.php';

    try {
        iniciarSessaoPainel();
        $usuario = $_SESSION['usuario_id'] ?? null;
        if (!is_string($usuario)) {
            if (session_id() !== $cookie) {
                header('Cache-Control: no-store');
            }
            return false;
        }
        header('Cache-Control: private, no-store');
        if (dadosConta($usuario, $banco) === null) {
            encerrarSessaoConta();
            return false;
        }
        return true;
    } catch (RuntimeException) {
        // Mantém a página acessível durante uma indisponibilidade da sessão ou do banco.
        header('Cache-Control: no-store');
        return false;
    } finally {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }
}

function tokenPainel(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function tokenPainelValido(): bool
{
    $enviado = $_POST['csrf'] ?? null;
    return is_string($enviado) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $enviado);
}

function emailPainelValido(string $email): bool
{
    return strlen($email) <= 200 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function registrarTentativaPainel(): bool
{
    $pasta = dirname(__DIR__) . '/logs';
    if (!is_dir($pasta) && !@mkdir($pasta, 0700) && !is_dir($pasta)) {
        throw new RuntimeException('Controle de tentativas indisponível.');
    }
    $arquivo = @fopen($pasta . '/tentativas-painel.json', 'c+');
    if ($arquivo === false) {
        throw new RuntimeException('Controle de tentativas indisponível.');
    }
    try {
        if (!flock($arquivo, LOCK_EX)) {
            throw new RuntimeException('Controle de tentativas indisponível.');
        }
        $conteudo = stream_get_contents($arquivo);
        $registros = $conteudo === '' ? [] : json_decode($conteudo, true, 512, JSON_THROW_ON_ERROR);
        $agora = time();
        $registros = array_filter($registros, static fn(array $registro): bool => $registro['expira'] > $agora);
        // Usa o endereço da conexão direta, sem confiar em cabeçalhos enviados pelo cliente.
        $origem = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
        $registro = $registros[$origem] ?? ['expira' => $agora + 300, 'total' => 0];
        if ($registro['total'] >= 10) {
            return false;
        }
        $registro['total']++;
        $registros[$origem] = $registro;
        $json = json_encode($registros, JSON_THROW_ON_ERROR);
        if (!rewind($arquivo) || fwrite($arquivo, $json) !== strlen($json)
            || !ftruncate($arquivo, strlen($json)) || !fflush($arquivo)) {
            throw new RuntimeException('Controle de tentativas indisponível.');
        }
        return true;
    } finally {
        fclose($arquivo);
    }
}

function autenticarConta(string $email, string $senha): ?array
{
    $usuario = false;
    if (emailPainelValido($email)) {
        $consulta = conectarBanco()->prepare('SELECT ID, SENHA_HASH, PAPEL FROM USUARIO WHERE EMAIL = :email');
        $consulta->execute(['email' => $email]);
        $usuario = $consulta->fetch();
    }
    $hash = $usuario === false ? HASH_LOGIN_INEXISTENTE : $usuario['SENHA_HASH'];
    $senhaValida = senhaContaValida($senha, $hash);
    return $senhaValida && $usuario !== false ? $usuario : null;
}

function senhaContaValida(string $senha, string $hash): bool
{
    $limite = str_starts_with($hash, '$2') ? 72 : 1024;
    return strlen($senha) <= $limite && !str_contains($senha, "\0") && password_verify($senha, $hash);
}

function dadosConta(string $id, ?PDO $banco = null): ?array
{
    $banco ??= conectarBanco();
    $data = $banco->getAttribute(PDO::ATTR_DRIVER_NAME) === 'oci'
        ? "TO_CHAR(CRIADO_EM, 'YYYY-MM-DD') AS CRIADO_EM"
        : 'CRIADO_EM';
    $consulta = $banco->prepare("SELECT EMAIL, $data, PAPEL FROM USUARIO WHERE ID = :id");
    $consulta->execute(['id' => $id]);
    $conta = $consulta->fetch();
    return $conta === false ? null : $conta;
}

function excluirConta(string $id, string $senha): bool
{
    $banco = conectarBanco();
    $consulta = $banco->prepare('SELECT SENHA_HASH FROM USUARIO WHERE ID = :id');
    $consulta->execute(['id' => $id]);
    $hash = $consulta->fetchColumn();
    if (!is_string($hash) || !senhaContaValida($senha, $hash)) {
        return false;
    }
    $exclusao = $banco->prepare('DELETE FROM USUARIO WHERE ID = :id AND SENHA_HASH = :hash');
    $exclusao->execute(['id' => $id, 'hash' => $hash]);
    return $exclusao->rowCount() === 1;
}

function encerrarSessaoConta(): void
{
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600, 'path' => $cookie['path'],
        'secure' => $cookie['secure'], 'httponly' => true, 'samesite' => 'Strict',
    ]);
    session_destroy();
}

function iniciarContaAutenticada(string $id): void
{
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Sessão indisponível.');
    }
    $_SESSION = ['usuario_id' => $id, 'ultima_atividade' => time()];
}

function criarContaVisitante(string $email, string $senha): ?string
{
    $banco = conectarBanco();
    $consulta = $banco->prepare(
        "INSERT INTO USUARIO (EMAIL, SENHA_HASH, PAPEL) VALUES (:email, :hash, 'visitante')"
    );
    try {
        $consulta->execute(['email' => $email, 'hash' => password_hash($senha, PASSWORD_ARGON2ID)]);
    } catch (PDOException $erro) {
        if ($erro->getCode() === '23505' || (int) ($erro->errorInfo[1] ?? 0) === 1) {
            return null;
        }
        throw $erro;
    }
    $consulta = $banco->prepare('SELECT ID FROM USUARIO WHERE EMAIL = :email');
    $consulta->execute(['email' => $email]);
    $id = $consulta->fetchColumn();
    if ($id === false) {
        throw new RuntimeException('Conta indisponível.');
    }
    return (string) $id;
}
