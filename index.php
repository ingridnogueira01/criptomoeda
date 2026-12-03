<?php

require "config.php";

header("Content-Type: application/json; charset=utf-8");

$rota = $_GET["rota"] ?? "criptomoedas";
$idUsuario = intval($_GET["idUsuario"] ?? 1);

$dados = json_decode(file_get_contents("php://input"), true) ?? [];

function resposta($dados) {
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

try {

    // LISTAR CRIPTOMOEDAS
    if ($rota == "criptomoedas") {

        $sql = $con->query("
            SELECT c.*,
            (SELECT h.valorAtual
             FROM HistoricoPreco h
             WHERE h.idCripto = c.idCripto
             ORDER BY h.dataHora DESC
             LIMIT 1) AS valorAtual
            FROM Criptomoeda c
        ");

        resposta($sql->fetchAll(PDO::FETCH_ASSOC));
    }

    // LISTAR USUARIOS
    elseif ($rota == "usuarios") {

        $sql = $con->query("
            SELECT idUsuario, nome, email, ativo
            FROM Usuario
        ");

        resposta($sql->fetchAll(PDO::FETCH_ASSOC));
    }

    // CONSULTAR SALDO
    elseif ($rota == "saldo") {

        $sql = $con->prepare("
            SELECT * FROM Conta WHERE idUsuario = ?
        ");

        $sql->execute([$idUsuario]);

        resposta($sql->fetch(PDO::FETCH_ASSOC) ?: ["erro" => "Conta não encontrada."]);
    }

    // CONSULTAR CARTEIRA
    elseif ($rota == "carteiras") {

        $sql = $con->prepare("
            SELECT ca.*, cr.nome AS nomeCripto
            FROM Carteira ca
            INNER JOIN Criptomoeda cr ON ca.idCripto = cr.idCripto
            WHERE ca.idUsuario = ?
        ");

        $sql->execute([$idUsuario]);

        resposta($sql->fetchAll(PDO::FETCH_ASSOC));
    }

    // CONSULTAR TRANSACOES
    elseif ($rota == "transacoes") {

        $sql = $con->prepare("
            SELECT t.*, c.nome AS nomeCripto
            FROM Transacao t
            INNER JOIN Criptomoeda c ON t.idCripto = c.idCripto
            WHERE t.idUsuario = ?
            ORDER BY t.dataTransacao DESC
        ");

        $sql->execute([$idUsuario]);

        resposta($sql->fetchAll(PDO::FETCH_ASSOC));
    }

    // CADASTRAR USUARIO
    elseif ($rota == "cadastro" && $_SERVER["REQUEST_METHOD"] == "POST") {

        $sql = $con->prepare("
            INSERT INTO Usuario
            (nome, email, telefone, cpf, cep, estado, cidade,
             rua, bairro, numero, emailConfirmado, ativo)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0)
        ");

        $sql->execute([
            $dados["nome"],
            $dados["email"],
            $dados["telefone"],
            $dados["cpf"],
            $dados["cep"],
            $dados["estado"],
            $dados["cidade"],
            $dados["rua"],
            $dados["bairro"],
            $dados["numero"]
        ]);

        $novoId = $con->lastInsertId();

        $conta = $con->prepare("
            INSERT INTO Conta (idUsuario, saldo, moeda)
            VALUES (?, 0, 'BRL')
        ");

        $conta->execute([$novoId]);

        resposta([
            "mensagem" => "Cadastro realizado! Confirme seu e-mail para ativar a conta.",
            "idUsuario" => $novoId
        ]);
    }

    // CONFIRMAR EMAIL (SIMULACAO PARA O PROJETO)
    elseif ($rota == "confirmar" && $_SERVER["REQUEST_METHOD"] == "POST") {

        $sql = $con->prepare("
            UPDATE Usuario
            SET emailConfirmado = 1, ativo = 1
            WHERE idUsuario = ?
        ");

        $sql->execute([$dados["idUsuario"]]);

        resposta(["mensagem" => "E-mail confirmado e conta ativada!"]);
    }

    // COMPRAR OU VENDER
    elseif ($rota == "operar" && $_SERVER["REQUEST_METHOD"] == "POST") {

        $idUsuario = intval($dados["idUsuario"]);
        $idCripto = intval($dados["idCripto"]);
        $tipo = strtoupper($dados["tipo"]);
        $quantidade = floatval($dados["quantidade"]);

        if (!in_array($tipo, ["COMPRA", "VENDA"]) || $quantidade <= 0) {
            resposta(["erro" => "Informe uma operação e quantidade válidas."]);
        }

        $con->beginTransaction();

        $preco = $con->prepare("
            SELECT valorAtual FROM HistoricoPreco
            WHERE idCripto = ?
            ORDER BY dataHora DESC LIMIT 1
        ");

        $preco->execute([$idCripto]);
        $valor = $preco->fetchColumn();

        if ($valor === false) {
            $consulta = $con->prepare("
                SELECT valorMaximo FROM Criptomoeda WHERE idCripto = ?
            ");
            $consulta->execute([$idCripto]);
            $valor = $consulta->fetchColumn();
        }

        if ($valor === false) {
            throw new Exception("Criptomoeda não encontrada.");
        }

        $total = $valor * $quantidade;

        $conta = $con->prepare("
            SELECT saldo FROM Conta WHERE idUsuario = ? FOR UPDATE
        ");

        $conta->execute([$idUsuario]);
        $saldo = $conta->fetchColumn();

        if ($saldo === false) {
            throw new Exception("Conta não encontrada.");
        }

        $carteira = $con->prepare("
            SELECT quantidade FROM Carteira
            WHERE idUsuario = ? AND idCripto = ? FOR UPDATE
        ");

        $carteira->execute([$idUsuario, $idCripto]);
        $quantidadeAtual = $carteira->fetchColumn();

        if ($tipo == "COMPRA") {

            if ($saldo < $total) {
                throw new Exception("Saldo insuficiente para realizar a compra.");
            }

            $atualizar = $con->prepare("
                UPDATE Conta SET saldo = saldo - ? WHERE idUsuario = ?
            ");
            $atualizar->execute([$total, $idUsuario]);

            if ($quantidadeAtual === false) {
                $inserir = $con->prepare("
                    INSERT INTO Carteira (idUsuario, idCripto, quantidade)
                    VALUES (?, ?, ?)
                ");
                $inserir->execute([$idUsuario, $idCripto, $quantidade]);
            } else {
                $atualizar = $con->prepare("
                    UPDATE Carteira SET quantidade = quantidade + ?
                    WHERE idUsuario = ? AND idCripto = ?
                ");
                $atualizar->execute([$quantidade, $idUsuario, $idCripto]);
            }

        } else {

            if ($quantidadeAtual === false || $quantidadeAtual < $quantidade) {
                throw new Exception("Quantidade insuficiente na carteira.");
            }

            $atualizar = $con->prepare("
                UPDATE Carteira SET quantidade = quantidade - ?
                WHERE idUsuario = ? AND idCripto = ?
            ");
            $atualizar->execute([$quantidade, $idUsuario, $idCripto]);

            $atualizar = $con->prepare("
                UPDATE Conta SET saldo = saldo + ? WHERE idUsuario = ?
            ");
            $atualizar->execute([$total, $idUsuario]);
        }

        $inserir = $con->prepare("
            INSERT INTO Transacao
            (idUsuario, idCripto, tipo, quantidade, valorUnitario, valorTotal)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $inserir->execute([
            $idUsuario, $idCripto, $tipo, $quantidade, $valor, $total
        ]);

        $con->commit();

        resposta(["mensagem" => "Operação realizada com sucesso!"]);
    }

    else {
        resposta(["erro" => "Rota não encontrada."]);
    }

} catch (Throwable $e) {

    if ($con->inTransaction()) {
        $con->rollBack();
    }

    resposta(["erro" => $e->getMessage()]);
}

?>
