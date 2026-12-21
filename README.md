# FeelsTheSong

Adivinhe a música por trechos do iTunes: diário, infinito e salas com outros jogadores.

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

## Verificações

```bash
php artisan test
vendor/bin/pint
vendor/bin/phpstan analyse --memory-limit=1G
npm run lint:check && npm run format:check && npm run types:check
```

## Painel `/admin`

O acesso exige o e-mail em `ADMIN_EMAILS` **e** um segundo fator (app autenticador). No primeiro login o painel pede para configurar o app e mostra os códigos de recuperação; a página de perfil troca o autenticador e gera novos códigos. Mudar o e-mail do perfil tira o acesso, porque `ADMIN_EMAILS` usa o e-mail.

Depois do deploy rode `php artisan migrate --force` **antes** do primeiro login (a migration cria as colunas do segundo fator).

O segredo fica criptografado com o `APP_KEY`. Ao trocar o `APP_KEY`, ponha o antigo em `APP_PREVIOUS_KEYS`, senão o segredo fica ilegível e o admin fica trancado.

Perdeu o celular e os códigos? Zere o segundo fator e entre de novo para configurar outro:

```bash
php artisan tinker --execute="App\\Models\\User::where('email', 'voce@example.com')->update(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null]);"
```

Login, falha de login e logout do painel vão para o log (`admin.login`, `admin.login_failed`, `admin.logout`) com o id do usuário e o IP. Um código do segundo fator errado e o bloqueio por excesso de tentativas não geram evento.
