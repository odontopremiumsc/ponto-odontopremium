# Ponto Eletrônico — Odonto Premium

Sistema de ponto pelo celular: o funcionário abre o site, tira uma **selfie**, o **GPS** confirma que ele está na clínica e o **horário do servidor** é registrado. Você acompanha tudo num painel com **banco de horas** e **horas extras**.

---

## 1. O que você precisa

- Uma **hospedagem com PHP** (Hostinger, HostGator, Locaweb, KingHost etc. — o plano mais simples serve).
- Um **domínio ou subdomínio**, ex.: `ponto.odontopremium.com.br`.
- **SSL / https ativado** (quase todas as hospedagens dão grátis com "Let's Encrypt"). **Sem https a câmera e o GPS do celular não funcionam.**

Requisitos técnicos: PHP 7.4 ou superior (recomendado 8.1+), extensões PDO SQLite e GD (vêm ativas por padrão).
Não é preciso criar banco de dados: o sistema usa um arquivo SQLite que se cria sozinho.

## 2. Instalação (passo a passo)

1. No painel da hospedagem, crie o subdomínio (ex.: `ponto`) e **ative o SSL** para ele.
2. Abra o **Gerenciador de Arquivos** e entre na pasta do subdomínio (geralmente `public_html/ponto`).
3. Envie o arquivo `.zip` e use **Extrair**. Os arquivos (`index.php`, `admin`, `api` etc.) devem ficar direto dentro dessa pasta.
4. Confirme que a pasta `data` tem permissão de escrita (755 normalmente basta; se der erro, 775).
5. Acesse `https://ponto.seudominio.com.br/instalar.php` e crie seu usuário de administrador.
6. Pronto! Entre em `https://ponto.seudominio.com.br/admin/`.

## 3. Primeiros passos no painel

1. **Clínicas** → cadastre cada unidade. O jeito mais fácil: vá até a clínica com o celular, abra o painel e toque em **"Usar minha localização atual"**. Raio de 100 m funciona bem na maioria dos casos.
2. **Funcionários** → nome, CPF (é o login), uma senha numérica, e as **horas previstas por dia** (ex.: seg–sex 08:00, sáb 04:00 = 44h/semana). Não inclua o almoço.
3. Mande para cada funcionário o link `https://ponto.seudominio.com.br`. No celular, ele pode tocar em **"Adicionar à tela inicial"** e o ponto vira um "aplicativo".

## 4. Como funciona para o funcionário

1. Entra com CPF e senha (fica logado por 30 dias).
2. Vê o relógio, a câmera e a mensagem "Você está na clínica X".
3. Toca em **Registrar Entrada / Saída / Volta do intervalo**. Recebe um comprovante com número e código.
4. Em **Meu espelho**, ele vê os dias do mês e o próprio banco de horas.

Se ele estiver fora do raio da clínica, o sistema **não deixa registrar**. Para permitir e só marcar como "fora", mude `bloquear_fora_do_raio` para `false` em `config.php`.

## 5. Banco de horas e horas extras

- O sistema pareia as marcações do dia (entrada–saída, volta–saída) e compara com as horas previstas.
- **Tolerância de 10 min por dia** (CLT art. 58 §1º): pequenas diferenças não contam.
- **Falta** (dia útil sem marcação) desconta do banco automaticamente.
- **Feriados, atestados e férias**: cadastre em *Feriados e abonos*. Nesses dias a carga prevista fica zerada. Se a pessoa trabalhar num feriado, as horas viram crédito.
- **Pagou horas extras?** Em *Banco de horas*, escolha o funcionário e lance "Paguei horas extras". Isso desconta do banco.
- Se você cadastrar o **valor da hora** do funcionário, o painel mostra quanto daria pagar o saldo como hora extra com 50%.
- **Esqueceu de bater?** Em *Marcações → Lançar marcação manual*, com justificativa. Marcação errada? Use "Desconsiderar": ela sai do cálculo, mas continua guardada no histórico.
- Tudo pode ser **exportado para Excel** ou **impresso** (espelho de ponto mensal, para o funcionário assinar).

## 6. Segurança

- As selfies e o banco ficam na pasta `data`, protegida por `.htaccess`. O painel mostra um **alerta vermelho** se essa pasta estiver acessível pela internet. Isso pode acontecer em hospedagens com servidor **Nginx**, que ignoram o `.htaccess`. Nesse caso, peça ao suporte para bloquear o acesso à pasta `/data`.
- Senhas guardadas com criptografia (bcrypt). Há bloqueio de 15 min após 5 tentativas de senha erradas.
- O horário vem do servidor, não do celular. Cada marcação recebe um código encadeado (hash) com a anterior, o que dificulta adulteração.
- **Backup**: baixe de tempos em tempos a pasta `data` inteira (banco + fotos). Algumas hospedagens fazem backup automático.
- **LGPD**: selfie e localização são dados pessoais. Informe os funcionários por escrito (pode ser um termo simples ou uma cláusula no contrato) de que o ponto usa foto e GPS apenas no momento da marcação, para controle de jornada.

## 7. Limitações que é bom saber

- **Validade legal**: para valer como ponto eletrônico oficial perante o Ministério do Trabalho (REP-P, Portaria MTP 671/2021), o programa precisa de registro no INPI e de recursos específicos, como o arquivo AFD e um comprovante com assinatura digital. Este sistema é um ótimo controle interno e serve como prova de jornada, mas **não é homologado**. Converse com seu contador sobre usá-lo como controle oficial. A CLT só obriga controle de ponto acima de 20 funcionários por estabelecimento.
- Apps de "GPS falso" no Android podem enganar a localização. A selfie com carimbo de hora e local ajuda a inibir isso. Confira as fotos de vez em quando em *Hoje* e *Marcações*.
- Turnos que passam da meia-noite não são tratados (não é o caso de clínicas).

## 8. Ajustes em `config.php`

| Opção | Padrão | O que faz |
|---|---|---|
| `bloquear_fora_do_raio` | `true` | Impede bater ponto fora da clínica |
| `folga_precisao_gps_m` | `50` | Tolerância extra por imprecisão do GPS |
| `tolerancia_diaria_min` | `10` | Minutos de tolerância por dia |
| `adicional_hora_extra` | `0.50` | 50% de adicional |
| `sessao_dias` | `30` | Dias que o funcionário fica logado |

Para usar **MySQL** em vez de SQLite: crie o banco na hospedagem, troque `'driver' => 'mysql'` e preencha host, banco, usuário e senha **antes** de rodar o `instalar.php`.
