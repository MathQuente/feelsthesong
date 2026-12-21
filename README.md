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

## Verificações

```bash
php artisan test
vendor/bin/pint
vendor/bin/phpstan analyse --memory-limit=1G
npm run lint:check && npm run format:check && npm run types:check
```
