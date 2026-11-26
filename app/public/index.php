<?php

declare(strict_types=1);

function escapar(string $texto): string
{
    return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function lerCampo(string $nome): string
{
    return (string) filter_input(INPUT_POST, $nome);
}

function moeda(string $valor): string
{
    return 'R$ ' . number_format((float) $valor, 2, ',', '.');
}

function voltarAoInicio(): never
{
    header('Location: /', true, 303);
    exit;
}

header('Cache-Control: no-store');
ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$usuarioId = $_SESSION['usuario_id'] ?? null;
$cadastro = isset($_GET['cadastro']);
$erro = '';
$email = '';

try {
    $banco = require dirname(__DIR__) . '/db.php';
} catch (PDOException $excecao) {
    error_log('BolsoSmart: falha ao conectar ao MariaDB (' . $excecao->getCode() . ')');
    http_response_code(503);
    exit('O banco de dados está indisponível. Tente novamente em instantes.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], lerCampo('csrf'))) {
        http_response_code(403);
        exit('Recarregue a página e tente novamente.');
    }

    $acao = lerCampo('acao');
    if ($usuarioId === null && in_array($acao, ['entrar', 'cadastrar'], true)) {
        $cadastro = $acao === 'cadastrar';
        $email = strtolower(trim(lerCampo('email')));
        $senha = lerCampo('senha');

        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erro = 'Informe um e-mail válido.';
        } elseif ($cadastro && (strlen($senha) < 8 || strlen($senha) > 72 || str_contains($senha, "\0"))) {
            $erro = 'Use uma senha de 8 a 72 bytes.';
        } elseif ($cadastro) {
            try {
                $inserir = $banco->prepare('INSERT INTO usuarios (email, senha) VALUES (?, ?)');
                $inserir->execute([$email, password_hash($senha, PASSWORD_DEFAULT)]);
                $usuarioId = (int) $banco->lastInsertId();
            } catch (PDOException $excecao) {
                if (($excecao->errorInfo[1] ?? null) !== 1062) {
                    throw $excecao;
                }
                $erro = 'Esse e-mail já tem uma conta.';
            }
        } else {
            $buscar = $banco->prepare('SELECT id, senha FROM usuarios WHERE email = ?');
            $buscar->execute([$email]);
            $usuario = $buscar->fetch(PDO::FETCH_ASSOC);
            if ($usuario && strlen($senha) <= 72 && password_verify($senha, $usuario['senha'])) {
                $usuarioId = (int) $usuario['id'];
            } else {
                $erro = 'E-mail ou senha incorretos.';
            }
        }

        if ($usuarioId !== null) {
            session_regenerate_id(true);
            $_SESSION = ['usuario_id' => $usuarioId];
            voltarAoInicio();
        }
    } elseif ($usuarioId !== null && $acao === 'sair') {
        $_SESSION = [];
        session_regenerate_id(true);
        voltarAoInicio();
    } elseif ($usuarioId !== null && $acao === 'lancar') {
        $descricao = trim(lerCampo('descricao'));
        $tipo = lerCampo('tipo');
        $valor = str_replace(',', '.', trim(lerCampo('valor')));

        if (!preg_match('/\A.{1,100}\z/u', $descricao) || !in_array($tipo, ['receita', 'despesa'], true)) {
            $erro = 'Preencha a descrição e selecione o tipo.';
        } elseif (!preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', $valor) || (float) $valor <= 0) {
            $erro = 'Informe um valor positivo com até duas casas decimais, como 24,90.';
        } else {
            $inserir = $banco->prepare('INSERT INTO lancamentos (usuario_id, descricao, tipo, valor) VALUES (?, ?, ?, ?)');
            $inserir->execute([$usuarioId, $descricao, $tipo, $valor]);
            voltarAoInicio();
        }
    } else {
        http_response_code(400);
        exit('Ação inválida.');
    }
}

if ($usuarioId !== null) {
    $soma = $banco->prepare("SELECT
        COALESCE(SUM(CASE WHEN tipo = 'receita' THEN valor ELSE 0 END), 0) AS receitas,
        COALESCE(SUM(CASE WHEN tipo = 'despesa' THEN valor ELSE 0 END), 0) AS despesas,
        COALESCE(SUM(CASE WHEN tipo = 'receita' THEN valor ELSE -CAST(valor AS DECIMAL(12, 2)) END), 0) AS saldo
        FROM lancamentos WHERE usuario_id = ?");
    $soma->execute([$usuarioId]);
    $totais = $soma->fetch(PDO::FETCH_ASSOC);

    $listar = $banco->prepare('SELECT descricao, tipo, valor FROM lancamentos WHERE usuario_id = ? ORDER BY id DESC LIMIT 10');
    $listar->execute([$usuarioId]);
    $lancamentos = $listar->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>BolsoSmart</title>
    <link rel="stylesheet" href="/style.css">
</head>
<body>
    <header class="topo">
        <div class="largura">
            <a class="marca" href="/">Bolso<span>Smart</span></a>
            <?php if ($usuarioId !== null): ?>
                <form method="post" action="/">
                    <input type="hidden" name="csrf" value="<?= escapar($_SESSION['csrf']) ?>">
                    <button class="secundario" type="submit" name="acao" value="sair">Sair</button>
                </form>
            <?php endif; ?>
        </div>
    </header>

    <?php if ($usuarioId === null): ?>
        <main class="largura acesso">
            <section class="apresentacao">
                <p class="categoria">Assistente financeiro</p>
                <h1>Seu dinheiro, em ordem.</h1>
                <p>Registre o que entra e o que sai e veja quanto sobra no seu bolso.</p>
            </section>

            <section class="cartao" aria-labelledby="titulo-acesso">
                <h2 id="titulo-acesso"><?= $cadastro ? 'Crie sua conta' : 'Entre na sua conta' ?></h2>
                <?php if ($erro !== ''): ?>
                    <p class="erro" role="alert"><?= escapar($erro) ?></p>
                <?php endif; ?>
                <form class="campos" method="post" action="<?= $cadastro ? '/?cadastro' : '/' ?>">
                    <input type="hidden" name="csrf" value="<?= escapar($_SESSION['csrf']) ?>">
                    <label>E-mail
                        <input name="email" type="email" required maxlength="254" autocomplete="email" value="<?= escapar($email) ?>">
                    </label>
                    <label>Senha
                        <input name="senha" type="password" required autocomplete="<?= $cadastro ? 'new-password' : 'current-password' ?>" <?= $cadastro ? 'minlength="8"' : '' ?>>
                    </label>
                    <button type="submit" name="acao" value="<?= $cadastro ? 'cadastrar' : 'entrar' ?>"><?= $cadastro ? 'Criar conta' : 'Entrar' ?></button>
                </form>
                <p class="troca">
                    <?php if ($cadastro): ?>
                        Já tem conta? <a href="/">Entrar</a>
                    <?php else: ?>
                        É sua primeira vez? <a href="/?cadastro">Criar conta</a>
                    <?php endif; ?>
                </p>
            </section>
        </main>
    <?php else: ?>
        <main class="largura painel">
            <h1>Meu resumo</h1>
            <dl class="totais">
                <div class="cartao destaque"><dt>Saldo atual</dt><dd><?= moeda($totais['saldo']) ?></dd></div>
                <div class="cartao"><dt>Receitas</dt><dd><?= moeda($totais['receitas']) ?></dd></div>
                <div class="cartao"><dt>Despesas</dt><dd><?= moeda($totais['despesas']) ?></dd></div>
            </dl>

            <div class="movimentos">
                <section class="cartao" aria-labelledby="titulo-novo">
                    <h2 id="titulo-novo">Novo lançamento</h2>
                    <?php if ($erro !== ''): ?>
                        <p class="erro" role="alert"><?= escapar($erro) ?></p>
                    <?php endif; ?>
                    <form class="campos" method="post" action="/">
                        <input type="hidden" name="csrf" value="<?= escapar($_SESSION['csrf']) ?>">
                        <label>Descrição
                            <input name="descricao" required maxlength="100" placeholder="Ex.: Mercado" value="<?= escapar($descricao ?? '') ?>">
                        </label>
                        <label>Tipo
                            <select name="tipo" required>
                                <option value="despesa">Despesa</option>
                                <option value="receita" <?= ($tipo ?? '') === 'receita' ? 'selected' : '' ?>>Receita</option>
                            </select>
                        </label>
                        <label>Valor em reais
                            <input name="valor" required inputmode="decimal" maxlength="13" placeholder="0,00" value="<?= escapar($valor ?? '') ?>">
                        </label>
                        <button type="submit" name="acao" value="lancar">Salvar lançamento</button>
                    </form>
                </section>

                <section class="cartao" aria-labelledby="titulo-recentes">
                    <h2 id="titulo-recentes">Lançamentos recentes</h2>
                    <?php if ($lancamentos === []): ?>
                        <p class="vazio">Seus lançamentos aparecem aqui.</p>
                    <?php else: ?>
                        <ul class="lista">
                            <?php foreach ($lancamentos as $item): ?>
                                <li>
                                    <span><?= escapar($item['descricao']) ?><small><?= $item['tipo'] === 'receita' ? 'Receita' : 'Despesa' ?></small></span>
                                    <strong class="<?= $item['tipo'] ?>"><?= $item['tipo'] === 'receita' ? '+' : '−' ?> <?= moeda($item['valor']) ?></strong>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            </div>
        </main>
    <?php endif; ?>
</body>
</html>
