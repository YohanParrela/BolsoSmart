# BolsoSmart

Assistente financeiro pessoal. Crie uma conta, registre receitas e despesas e consulte seu saldo. O projeto usa PHP com Apache e MariaDB.

## Rodar com Docker

Abra o Docker Desktop com o WSL 2 habilitado. Se estiver usando XAMPP ou Laragon, encerre o ambiente local. No PowerShell, dentro da pasta do projeto, execute:

```powershell
Copy-Item .env.example .env
docker compose up -d --build
docker compose ps
```

Copie o `.env.example` só na primeira execução. A senha do exemplo é para desenvolvimento local. Você pode alterá-la no `.env` antes de iniciar o banco pela primeira vez.

Abra [http://localhost:8080](http://localhost:8080), clique em **Criar conta** e cadastre uma receita e uma despesa para conferir o saldo.

O serviço `web` usa `db` como host do MariaDB na rede do Compose. O banco cria as tabelas com `database/init.sql` na primeira inicialização. O volume `dados` guarda as contas e os lançamentos entre reinicializações.

Para verificar os logs ou parar o ambiente:

```powershell
docker compose logs web db
docker compose down
```
