# Ponto Eletrônico Odonto Premium — documentação técnica

Para o desenvolvedor que vai instalar, manter ou evoluir o sistema. Para o passo a passo de instalação, veja `LEIA-ME.md`.

## Stack

- **PHP 7.4+** (testado em 8.3), sem framework e sem Composer: é só copiar os arquivos e rodar.
- **PDO** com **SQLite** por padrão (arquivo `data/ponto.sqlite`) ou **MySQL** (troque em `config.php`).
- **GD**, opcional, para carimbar nome/data/local na selfie.
- Front-end em HTML + CSS + JavaScript puro (sem build). Para a câmera usa `getUserMedia` e para o GPS `navigator.geolocation`; os dois **exigem HTTPS**.
- PWA simples (`manifest.json`): o funcionário pode "instalar" o site no celular.

## Rodar localmente

```bash
php -S 127.0.0.1:8000
# abra http://127.0.0.1:8000/instalar.php
```
Em `localhost` o navegador libera câmera e GPS mesmo sem HTTPS.

## Estrutura

```
config.php            Configurações (fuso, banco, regras de GPS e jornada)
index.php             Funcionário: login (CPF + senha) e tela de bater ponto
meu-espelho.php       Funcionário: espelho do mês e banco de horas
api/marcar.php        POST JSON: recebe selfie (base64 JPEG) + lat/lng/precisão e grava a marcação
instalar.php          Cria as tabelas e o 1º admin; trava depois com data/instalado.lock
admin/                Painel do administrador
  index.php           Hoje: situação de cada funcionário + fotos
  marcacoes.php       Lista/filtro, lançamento manual, "desconsiderar", exportação CSV
  relatorio.php       Espelho mensal, banco de horas, lançamentos (HE paga, crédito, débito), CSV
  funcionarios.php    CRUD de funcionários (carga por dia da semana, valor/hora, início do ponto)
  clinicas.php        CRUD de unidades (lat/lng + raio em metros)
  abonos.php          Feriados (todos) e abonos individuais (atestado, férias)
  conta.php           Troca de senha e cadastro de outros administradores
  foto.php            Entrega a selfie apenas para administrador logado
inc/bootstrap.php     Sessão, PDO, CSRF, helpers, autenticação
inc/calc.php          Regras de cálculo (jornada, saldo, banco de horas)
inc/layout.php        Cabeçalhos/menus e a tabela do espelho (reaproveitada)
assets/               CSS, JS da tela de ponto (app.js) e ícone
data/                 Banco SQLite e selfies (data/fotos/AAAA/MM/*.jpg), protegida por .htaccess
```

## Banco de dados

| Tabela | Campos principais |
|---|---|
| `admins` | nome, email (único), senha_hash |
| `clinicas` | nome, endereco, lat, lng, raio_m, ativa |
| `funcionarios` | nome, cpf (único, só dígitos), senha_hash, cargo, clinica_id, `carga` (CSV de 7 valores em minutos, seg→dom, ex. `480,480,480,480,480,240,0`), valor_hora, inicio_ponto, ativo |
| `marcacoes` | funcionario_id, data_hora (**horário do servidor**), tipo, lat, lng, precisao_m, distancia_m, clinica_id, dentro_raio, foto, ip, user_agent, origem (`app`/`manual`), justificativa, invalidada, motivo_invalidacao, admin_id, hash |
| `abonos` | funcionario_id (NULL = todos, feriado), data, motivo |
| `movimentos_banco` | funcionario_id, data, minutos (+ crédito / − débito ou HE paga), descricao |

Nenhuma marcação é apagada. Corrigir significa marcar `invalidada=1` com motivo, ou lançar uma marcação `origem='manual'` com justificativa.
O campo `hash` encadeia cada marcação com a anterior (SHA-256), o que deixa adulterações direto no banco detectáveis.

## Fluxo da marcação (`api/marcar.php`)

1. Confere a sessão do funcionário e o token CSRF (header `X-CSRF`).
2. Valida a precisão do GPS (`precisao_maxima_m`) e calcula a distância (Haversine) até a clínica ativa mais próxima.
3. Fica "dentro" se `distância ≤ raio + min(precisão, folga_precisao_gps_m)`. Se `bloquear_fora_do_raio`, recusa quando está fora.
4. Valida a imagem (JPEG real, de 2 KB a 4 MB) e bloqueia marcação repetida em menos de `intervalo_minimo_entre_marcacoes_min`.
5. O tipo (Entrada/Saída/Volta do intervalo) vem da contagem de marcações válidas do dia.
6. Grava a foto carimbada e insere a marcação dentro de uma transação. Devolve um JSON de comprovante (NSR = id).

## Regras de cálculo (`inc/calc.php`)

- As marcações do dia são pareadas em ordem: (1ª, 2ª), (3ª, 4ª)… Se sobrar uma marcação ímpar, o dia fica sinalizado como "incompleto".
- Previsto do dia = `carga[dia da semana]`. Fica 0 se houver abono/feriado ou se a data for anterior a `inicio_ponto`.
- O saldo só conta para dias já encerrados (anteriores a hoje). Uma diferença de até `tolerancia_diaria_min` (10 min, CLT art. 58 §1º) vira 0.
- Banco acumulado = soma dos saldos desde `inicio_ponto` + soma de `movimentos_banco`.
- Valor estimado de HE = saldo positivo em horas × valor_hora × (1 + `adicional_hora_extra`).

Não tratados hoje: jornada que atravessa a meia-noite, adicional noturno, HE de 100% em domingo/feriado, limite legal de compensação do banco (6/12 meses).

## Segurança

- Senhas com `password_hash` (bcrypt). Bloqueio de 15 min após 5 tentativas (controle por sessão).
- CSRF em todos os POSTs; cookie de sessão `HttpOnly`, `SameSite=Lax` e `Secure` quando em HTTPS.
- `data/` e `inc/` negados por `.htaccess` (Apache). **Em Nginx**, bloqueie manualmente:
  ```nginx
  location ^~ /data/ { deny all; }
  location ^~ /inc/  { deny all; }
  location = /config.php { deny all; }
  ```
  O painel mostra um alerta vermelho se `data/instalado.lock` estiver acessível pela web.
- A raiz força HTTPS via `.htaccess`.

## Ideias de evolução

- Conformidade com REP-P (Portaria MTP 671/2021): geração do AFD/AEJ, comprovante em PDF com assinatura PAdES e registro no INPI.
- Reconhecimento facial comparando a selfie com a foto de cadastro.
- Detecção de GPS falso (mock location) num app nativo.
- Envio do comprovante por WhatsApp ou e-mail.
- Escalas variáveis e turnos noturnos.
- Backups automáticos da pasta `data/`.
