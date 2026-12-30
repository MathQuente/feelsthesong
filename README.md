# FeelsTheSong

Adivinhe a música por trechos do iTunes: diário, infinito e salas com outros jogadores.

## Músicas do computador

Para o que o iTunes não tem, o painel aceita MP3, M4A ou OGG de até 12 MB ("Enviar do computador"). O servidor guarda no banco um trecho de 30 s a partir do segundo escolhido, sem nenhuma tag, e uma capa opcional de 300 px. Precisa de `ffmpeg` instalado (a imagem Docker já traz). Título, artista, álbum e data são preenchidos quando o arquivo os traz. Cada música ocupa cerca de 0,6 MB do banco.

O PHP local costuma aceitar só 2 MB por arquivo. Para enviar maiores, suba o servidor assim:

```sh
PHP_INI_SCAN_DIR=:$PWD/docker/local-ini php artisan serve --no-reload
```

## Pedidos de música

Em `/pedidos` qualquer visitante pede uma música, sem se identificar. Os pedidos aparecem só no painel (**Pedidos**), onde são marcados como adicionados ou recusados. Cada endereço envia até 10 por minuto e 20 por dia, e com 500 pedidos sem resposta o formulário para de aceitar novos.

## Rodando localmente

```bash
composer setup
php artisan serve --port=8000
npm run dev
php artisan reverb:start   # tempo real das salas, na porta 8081
```

As salas funcionam sem o Reverb, mas só se atualizam a cada 5 segundos.

Antes de subir o Reverb, preencha no `.env` os valores `REVERB_APP_ID`, `REVERB_APP_KEY` e `REVERB_APP_SECRET` (qualquer texto aleatório serve em desenvolvimento). Sem eles o app usa só a atualização periódica.

Para jogar de outro aparelho na mesma rede, use `php artisan serve --host=0.0.0.0 --port=8000` e, no lugar do `npm run dev`, um `npm run build` (o servidor do Vite só responde no próprio computador). O Reverb já aceita conexões externas (fora de produção `allowed_origins` é `*`).

Em produção o Reverb só aceita o host de `APP_URL`. Se o site for aberto por outro host (domínio próprio e `*.onrender.com`, por exemplo), liste todos em `REVERB_ALLOWED_ORIGINS`, ou o tempo real cai em silêncio para a atualização de 5 segundos. Os valores de produção do `.env.example` ficam comentados no fim do arquivo.

Cada processo do Reverb aceita até 500 conexões simultâneas (uma por aba numa sala) e 60 mensagens por minuto em cada uma, e recusa eventos enviados pelo cliente. Acima do limite, a aba se atualiza só pela consulta periódica até ser recarregada. Ajuste com `REVERB_APP_MAX_CONNECTIONS` (`0` remove o limite) e reinicie o Reverb.

## Deploy (Render + Neon)

O `Dockerfile` sobe nginx, PHP e Reverb num container só, e o `render.yaml` descreve o serviço no plano gratuito. Nesse plano o serviço dorme após 15 minutos sem acesso e o primeiro acesso depois disso demora de 30 a 60 segundos. Ele não se mantém acordado de propósito: as 750 horas por mês são da conta inteira, e outro serviço já fica ligado o mês todo. A tarefa diária (`docker/keep-awake.sh`) roda quando o serviço sobe e, enquanto ele estiver acordado, a cada virada de dia.

1. **Banco:** crie um projeto no Neon na região `us-east-1`, perto da `virginia` usada no `render.yaml` (a região do Render não muda depois). Copie a conexão **direta** (sem `-pooler` no endereço), com `?sslmode=require`.
2. **Segredos:** `APP_KEY` sai de `php artisan key:generate --show` (com o `base64:`). Para `REVERB_APP_ID`, `REVERB_APP_KEY` e `REVERB_APP_SECRET` use `openssl rand -hex 16`, um para cada. A chave vai no endereço do websocket, então não use base64.
3. **Serviço:** no Render, crie um Blueprint apontando para o repositório e preencha as variáveis pedidas. `ADMIN_EMAILS` é o seu e-mail. O endereço `*.onrender.com` vira o `APP_URL` sozinho; com domínio próprio, defina `APP_URL`. O primeiro deploy cria as tabelas.
4. **Conteúdo e admin:** o plano gratuito não tem terminal, então rode da sua máquina. Crie um `.env.producao` (ignorado pelo git) com `DB_URL=...` e `DB_SSLMODE=require`, sem aspas, e execute:

```bash
docker build -t feelsthesong --build-arg REVERB_APP_KEY=local .
docker run --rm --env-file .env.producao -v "$PWD/database/database.sqlite:/data/catalogue.sqlite:ro" feelsthesong php artisan app:copy-catalogue /data/catalogue.sqlite
docker run --rm -it --env-file .env.producao feelsthesong php artisan make:filament-user
```

A cópia leva músicas e desafios diários e só roda num banco sem músicas. Use no admin o mesmo e-mail de `ADMIN_EMAILS` e uma senha forte; o segundo fator é pedido no primeiro login.

5. **Depois de subir:** abra o site com o console do navegador e, se a CSP não acusar nada, defina `CSP_ENFORCE=true`. Entre numa sala em dois aparelhos para ver o tempo real, e configure o backup do banco.

Os limites por IP confiam no `CF-Connecting-IP`, que o Cloudflare na frente do Render define. Confirme que o visitante não consegue forjar, mandando 35 pedidos com um IP diferente em cada:

```bash
for i in $(seq 35); do curl -s -o /dev/null -w '%{http_code}\n' -H "CF-Connecting-IP: 10.0.0.$i" "https://SEU-APP.onrender.com/infinite/next?category=geral"; done
```

Os últimos devem ser recusados (429, ou 403 pelo Cloudflare). Se todos derem 200, os limites podem ser burlados e o `docker/nginx.conf` precisa mudar.

## Resultados

O painel mostra, em **Resultados** de cada modo, quantas partidas do desafio do dia terminaram, quantas acertaram e em qual tentativa, separando quem jogou no próprio dia de quem jogou depois. Nada identifica o jogador: são só somas por música.

- Conta partidas, não pessoas: outro aparelho ou uma aba anônima contam de novo.
- Quem começa e não termina não entra, nem o navegador logado no painel.
- Dá para forjar chamando a rota direto; o limite por IP só reduz.
- A soma é da música: se ela saiu em dois dias, os dois mostram o total; se sair de um dia no ar, os números somem da tela. Excluir a música apaga a soma dela.

## Temas

O seletor no topo grava a escolha no cookie `theme`. Cada tema de data só aparece no menu durante a época dele, e a escolha dele termina junto com ela. Quem nunca escolheu vê o tema da época (`app/Support/Theme.php`, horário de Brasília):

| Tema | Quando |
|---|---|
| Natal | 1 a 26 de dezembro |
| Ano Novo | 27 de dezembro a 2 de janeiro |
| Carnaval | os 11 dias antes da Quarta de Cinzas e ela mesma |
| Sistema (claro ou escuro do aparelho) | resto do ano |

As cores e os efeitos das três datas ficam em `resources/css/festive.css`.

## Verificações

```bash
php artisan test
vendor/bin/pint
vendor/bin/phpstan analyse --memory-limit=1G
npm run lint:check && npm run format:check && npm run types:check && npm run test:js
```

O `test:js` importa TypeScript direto no Node e pede a versão 22.18 ou mais nova.

## Painel `/admin`

**Dias que já foram ao ar:** em Agenda, "Criar dia" aceita datas passadas e "Editar" troca a música de um dia no ar (hoje incluído). O dia trocado volta como não jogado; a música que sai volta para a fila (desative antes se ela tiver problema). Uma música agendada é movida, e a data que ela deixa recebe outra. Criar um dia antigo muda os números dos desafios seguintes.

**Pôr no nº 1:** em Agenda, num dia que ainda não saiu (ou em vários marcados), **Pôr no nº 1** dá à música um dia novo antes do primeiro do modo; em lote, na ordem das datas em que estavam. Nenhum dia já no ar muda, mas os números dos desafios seguintes mudam. Os dias à frente sobem para cobrir o buraco, e a agenda termina um dia antes por música. Ficam de fora as que já saíram antes, as desativadas e as com dado faltando. Dias até hoje ficam públicos na hora e não dá para apagá-los.

**Resultado de quem já jogou:** quando **Embaralhar** muda um dia que já saiu, o resultado salvo no navegador passa para o dia novo da música, desde que esse dia já tivesse passado na hora da mudança. Hoje e os dias seguintes chegam como não jogados. A sequência pode quebrar. Fica registrado em `retired_days`; "Editar" um dia e desativar uma música não entram nisso.

**Vários dias de uma vez:** na lista de músicas de um modo, marque-as e use **Colocar em dias**: elas entram misturadas nos dias logo antes do primeiro ou depois do último, um dia cada. Ficam de fora as que já têm dia, as desativadas e as com dado faltando. Dias no passado ficam públicos na hora.

**Agenda automática:** quando o serviço sobe e a cada virada de dia (`app:top-up-schedule`, chamado por `docker/keep-awake.sh`), o modo com menos de 60 dias à frente é completado até 90. Primeiro entram as músicas sem dia; depois, músicas novas: no Geral, as mais tocadas na Deezer de artistas do catálogo e parecidos; em anime, aberturas e encerramentos do AnimeThemes; em games, outras faixas das trilhas oficiais dos jogos já cadastrados (jogos novos não são descobertos). Só entra o que casa com certeza no iTunes. Se restarem menos de 14 dias, voltam as que saíram há mais tempo. No painel, o filtro **Entraram sozinhas** lista o que foi adicionado assim; para tirar uma, **desative** (excluída, ela pode voltar). `--dry-run --force` mostra quantas seriam achadas sem gravar nada.

Em cada modo, **Importar em lote** aceita até 100 linhas `Artista - Música`. No Geral, uma linha só com o artista vira as músicas mais tocadas dele (no Deezer) que ainda não estão no catálogo: 10, 20, 50 ou 100. O painel procura cada uma no iTunes, começa pela versão mais tocada no Deezer e mostra uma lista para conferir: nada é gravado antes de clicar em **Adicionar**. Instrumental, playback, karaokê, remix e ao vivo não são oferecidos. A busca leva alguns segundos por linha e precisa da aba aberta; o lote fica guardado por 6 horas.

O acesso exige o e-mail em `ADMIN_EMAILS` **e** um segundo fator (app autenticador). No primeiro login o painel pede para configurar o app e mostra os códigos de recuperação; a página de perfil troca o autenticador e gera novos códigos. Mudar o e-mail do perfil tira o acesso, porque `ADMIN_EMAILS` usa o e-mail.

No deploy as migrations rodam na inicialização do container, inclusive a que cria as colunas do segundo fator.

O segredo fica criptografado com o `APP_KEY`. Ao trocar o `APP_KEY`, ponha o antigo em `APP_PREVIOUS_KEYS`, senão o segredo fica ilegível e o admin fica trancado.

Perdeu o celular e os códigos? Zere o segundo fator e entre de novo para configurar outro:

```bash
php artisan tinker --execute="App\\Models\\User::where('email', 'voce@example.com')->update(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null]);"
```

Login, falha de login e logout do painel vão para o log (`admin.login`, `admin.login_failed`, `admin.logout`) com o id do usuário e o IP. Um código do segundo fator errado e o bloqueio por excesso de tentativas não geram evento.
