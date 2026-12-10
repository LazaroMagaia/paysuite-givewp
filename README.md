# PaySuite for GiveWP

Plugin de WordPress que permite aceitar doações no [GiveWP](https://wordpress.org/plugins/give/) através do [PaySuite](https://paysuite.tech) (M-Pesa, e-Mola, Mkesh, cartão e pagamento por referência).

O doador é redirecionado para o checkout do PaySuite, paga, e o PaySuite avisa o site por webhook para a doação passar a **Concluída**.

## Requisitos

- WordPress 6.0 ou superior
- PHP 7.4 ou superior
- GiveWP instalado e ativo (testado com 4.20)
- Moeda do GiveWP definida como **Metical (MZN)**
- Conta PaySuite com token de API e segredo de webhook

## Instalação

1. Copie a pasta `paysuite-givewp` para `wp-content/plugins/`.
2. Ative **PaySuite for GiveWP** em *Plugins*.
3. Vá a **Donations → Settings → General → Currency** e escolha *Metical (MZN)*.

## Configuração

1. Abra **Donations → Settings → Payment Gateways → PaySuite** e preencha:
   - **Token da API**: token da sua conta PaySuite.
   - **Segredo do webhook**: usado para validar a assinatura `X-Signature`.
2. Em **Payment Gateways → Gateways**, marque **PaySuite** como ativo e grave.
3. Funciona nos formulários do construtor visual e nos formulários antigos (option-based).

## Como funciona

1. O doador escolhe o PaySuite e submete o formulário.
2. O plugin procura o contacto do doador no PaySuite pelo email. Se existir, usa o `contact_id`; se não, cria-o (nome, email e telefone em formato E.164 quando possível).
3. O plugin cria o pagamento (`POST /payments`) com a referência `GIVE<id da doação>` e redireciona o doador para o `checkout_url`.
4. Depois de pagar, o doador volta ao site e é levado ao recibo do GiveWP.
5. O PaySuite chama o webhook e a doação é atualizada.

### Webhook

Endereço:

```
https://O-SEU-SITE/wp-json/paysuite-givewp/v1/webhook
```

- Método `POST`, com o cabeçalho `X-Signature` (HMAC-SHA256 do corpo bruto com o segredo do webhook).
- Eventos tratados: `payment.success` (doação concluída) e `payment.failed` (doação falhada).
- É idempotente: repetir o mesmo webhook não duplica nada, e uma doação já concluída nunca passa a falhada.
- O endereço é enviado ao PaySuite em cada pagamento (`callback_url`).

### Regresso do checkout

O PaySuite recebe um `return_url` curto e sem parâmetros (`/wp-json/paysuite-givewp/v1/return/<token>`), que depois redireciona para o recibo completo do GiveWP. O token é assinado, por isso não permite abrir o recibo de outra doação.

> O `POST /payments` devolve erro 500 com o URL de recibo longo do GiveWP (com `?` e vários `&`). Por isso o plugin não o envia diretamente.

## Estrutura

```
paysuite-givewp/
├── paysuite-givewp.php              Ficheiro principal, hooks e links do plugin
├── assets/js/gateway.js             Gateway no construtor visual de formulários
└── includes/
    ├── class-paysuite-settings.php  Definições (token e segredo do webhook)
    ├── class-paysuite-client.php    Cliente da API (pagamentos e contactos)
    ├── class-paysuite-gateway.php   Gateway do GiveWP (createPayment)
    └── class-paysuite-webhook.php   Webhook e rota de regresso
```

## Desenvolvimento local

O PaySuite não consegue chamar `localhost`. Para testar o webhook localmente:

1. Exponha o site com um túnel (por exemplo `ngrok http 8062`).
2. Defina o URL público no `wp-config.php` (ou em `WORDPRESS_CONFIG_EXTRA` no Docker):

```php
define( 'PAYSUITE_GIVEWP_PUBLIC_URL', 'https://xxxx.ngrok-free.app' );
```

Só o `callback_url` usa este valor. Para simular um webhook:

```bash
BODY='{"event":"payment.success","data":{"id":"teste123","reference":"GIVE12"}}'
SIG=$(printf '%s' "$BODY" | openssl dgst -sha256 -hmac "SEGREDO" | awk '{print $2}')

curl -i -X POST "http://localhost:8062/?rest_route=/paysuite-givewp/v1/webhook" \
  -H "Content-Type: application/json" \
  -H "X-Signature: $SIG" \
  -d "$BODY"
```

Respostas: `200` (processado), `401` (assinatura inválida).

## Resolução de problemas

| Sintoma | Causa provável |
| --- | --- |
| O PaySuite não aparece em *Enabled Gateways* | O gateway tem de implementar `enqueueScript()` e existir `assets/js/gateway.js` |
| `Server Error` ao doar | O PaySuite devolveu erro: ative `WP_DEBUG_LOG` e procure `PaySuite API` em `wp-content/debug.log` |
| "O PaySuite só aceita doações em MZN" | Moeda do GiveWP diferente de Metical |
| "Token do PaySuite não configurado" | Falta o token em *Payment Gateways → PaySuite* |
| Webhook devolve `401` | Segredo do webhook diferente do configurado no PaySuite |
| 404 ao voltar do checkout | Vá a *Settings → Permalinks* e grave para renovar as rotas |

Depois de depurar, ponha `WP_DEBUG` a `false` e apague o `debug.log`.

## Limitações

- Só aceita doações em **MZN**.
- Reembolsos ainda não são suportados.
- O telefone só é enviado ao PaySuite se estiver em formato E.164 ou for um número moçambicano (`8X XXX XXXX`).

## Licença

GPL-2.0-or-later. Ver o ficheiro `LICENSE`.# paysuite-givewp
# paysuite-givewp
