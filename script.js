const API = "../back/index.php";
let usuarioAtual = 1;

async function buscar(rota, id = usuarioAtual) {
    const resposta = await fetch(
        `${API}?rota=${rota}&idUsuario=${id}`
    );
    return await resposta.json();
}

async function carregarSaldo() {
    const dados = await buscar("saldo");

    if (dados.erro) {
        document.getElementById("saldo").textContent = dados.erro;
        return;
    }

    document.getElementById("saldo").textContent =
        Number(dados.saldo).toLocaleString("pt-BR", {
            style: "currency",
            currency: dados.moeda || "BRL"
        });
}

async function carregarMoedas() {
    const dados = await buscar("criptomoedas");
    const lista = document.getElementById("lista-moedas");
    const select = document.getElementById("cripto-operacao");

    if (dados.erro) {
        lista.textContent = dados.erro;
        return;
    }

    lista.innerHTML = "";
    select.innerHTML = "";

    dados.forEach(moeda => {
        const preco = moeda.valorAtual || moeda.valorMaximo;

        lista.innerHTML += `
            <div class="item">
                <h3>${moeda.nome}</h3>
                <p>${moeda.descricao || "Sem descrição"}</p>
                <p><strong>Valor atual:</strong> R$ ${Number(preco).toFixed(2)}</p>
                <p><strong>Máximo:</strong> R$ ${Number(moeda.valorMaximo).toFixed(2)}</p>
                <p><strong>Mínimo:</strong> R$ ${Number(moeda.valorMinimo).toFixed(2)}</p>
                <p><strong>Criação:</strong> ${moeda.dataCriacao || "Não informada"}</p>
                <p><strong>Lançamento:</strong> ${moeda.dataLancamento || "Não informado"}</p>
                <p><a href="${moeda.site}" target="_blank">Site oficial</a></p>
            </div>
        `;

        select.innerHTML += `
            <option value="${moeda.idCripto}">${moeda.nome}</option>
        `;
    });
}

async function carregarCarteira() {
    const dados = await buscar("carteiras");
    const lista = document.getElementById("lista-carteiras");

    if (dados.erro) {
        lista.textContent = dados.erro;
        return;
    }

    if (dados.length === 0) {
        lista.textContent = "Sua carteira ainda está vazia.";
        return;
    }

    lista.innerHTML = dados.map(item => `
        <div class="item">
            <h3>${item.nomeCripto}</h3>
            <p>Quantidade: ${Number(item.quantidade).toFixed(8)}</p>
            <p>Usuário: ${item.idUsuario}</p>
        </div>
    `).join("");
}

async function carregarTransacoes() {
    const dados = await buscar("transacoes");
    const lista = document.getElementById("lista-transacoes");

    if (dados.erro) {
        lista.textContent = dados.erro;
        return;
    }

    if (dados.length === 0) {
        lista.textContent = "Nenhuma operação registrada.";
        return;
    }

    lista.innerHTML = `
        <table>
            <thead>
                <tr>
                    <th>Moeda</th>
                    <th>Operação</th>
                    <th>Quantidade</th>
                    <th>Valor total</th>
                    <th>Data</th>
                </tr>
            </thead>
            <tbody>
                ${dados.map(item => `
                    <tr>
                        <td>${item.nomeCripto}</td>
                        <td>${item.tipo}</td>
                        <td>${item.quantidade}</td>
                        <td>R$ ${Number(item.valorTotal).toFixed(2)}</td>
                        <td>${item.dataTransacao}</td>
                    </tr>
                `).join("")}
            </tbody>
        </table>
    `;
}

async function atualizarPagina() {
    await carregarSaldo();
    await carregarMoedas();
    await carregarCarteira();
    await carregarTransacoes();
}

// CADASTRO
document.getElementById("form-cadastro").addEventListener("submit", async function(event) {
    event.preventDefault();

    const formulario = new FormData(this);
    const dados = Object.fromEntries(formulario.entries());

    try {
        const resposta = await fetch(`${API}?rota=cadastro`, {
            method: "POST",
            headers: {"Content-Type": "application/json"},
            body: JSON.stringify(dados)
        });

        const resultado = await resposta.json();

        document.getElementById("mensagem-cadastro").textContent =
            resultado.mensagem || resultado.erro;

        if (resultado.idUsuario) {
            document.getElementById("id-confirmacao").value =
                resultado.idUsuario;
            this.reset();
        }

    } catch (erro) {
        document.getElementById("mensagem-cadastro").textContent =
            "Não foi possível realizar o cadastro.";
    }
});

// CONFIRMAÇÃO DE E-MAIL
document.getElementById("botao-confirmar").addEventListener("click", async function() {
    const id = document.getElementById("id-confirmacao").value;

    if (!id) {
        document.getElementById("mensagem-confirmacao").textContent =
            "Digite o ID do usuário.";
        return;
    }

    const resposta = await fetch(`${API}?rota=confirmar`, {
        method: "POST",
        headers: {"Content-Type": "application/json"},
        body: JSON.stringify({idUsuario: id})
    });

    const resultado = await resposta.json();

    document.getElementById("mensagem-confirmacao").textContent =
        resultado.mensagem || resultado.erro;
});

// COMPRA E VENDA
document.getElementById("form-operacao").addEventListener("submit", async function(event) {
    event.preventDefault();

    const dados = {
        idUsuario: Number(document.getElementById("usuario-operacao").value),
        idCripto: Number(document.getElementById("cripto-operacao").value),
        tipo: document.getElementById("tipo-operacao").value,
        quantidade: Number(document.getElementById("quantidade-operacao").value)
    };

    const mensagem = document.getElementById("mensagem-operacao");

    try {
        const resposta = await fetch(`${API}?rota=operar`, {
            method: "POST",
            headers: {"Content-Type": "application/json"},
            body: JSON.stringify(dados)
        });

        const resultado = await resposta.json();

        mensagem.textContent = resultado.mensagem || resultado.erro;

        if (resultado.mensagem) {
            usuarioAtual = dados.idUsuario;
            await atualizarPagina();
            document.getElementById("form-operacao").reset();
        }

    } catch (erro) {
        mensagem.textContent = "Erro ao realizar a operação.";
    }
});

atualizarPagina();