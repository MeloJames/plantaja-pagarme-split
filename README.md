# PlantaJá Pagar.me Split

Este plugin atua como uma bridge (ponte) de integração transparente entre o **WooCommerce**, o **Dokan Multivendor** e a **API V5 do Pagar.me**. Ele permite realizar Split (divisão) de pagamentos automático no checkout entre os vendedores da plataforma (Dokan) e o administrador do marketplace.

---

## 🚀 Funcionalidades

- **Checkout Transparente completo:** Suporte a **Cartão de Crédito**, **Pix** e **Boleto Bancário**.
- **Split Automático:** Divisão de valores em tempo real com base nas comissões configuradas no Dokan.
- **Opções de Parcelamento Intuitivas:** Menu dropdown limpo com os valores das parcelas formatados em texto simples (sem exibição de tags HTML).
- **Cálculo de Juros Proporcional:** Aplicação de juros simples nas parcelas excedentes ao limite sem juros, com divisão proporcional do rendimento dos juros entre o administrador e o vendedor.
- **Interface Otimizada:** Detecção e realce visual em tempo real das bandeiras do cartão de crédito digitado (Visa, Mastercard, Amex, Elo, Hipercard).
- **Diagnóstico Avançado de Erros:** Exibição da mensagem de erro real retornada pela API do Pagar.me no checkout, ajudando o cliente e o lojista a identificarem problemas instantaneamente (ex: *action_forbidden*, chave inválida, recebedor inativo, etc.).

---

## 🛠️ Pré-requisitos

1. **WordPress** instalado.
2. **WooCommerce** ativo.
3. **Dokan Multivendor** instalado e configurado com comissões de vendedores.
4. Conta ativa no **Pagar.me V5** (com a funcionalidade de **Split** e **PSP** habilitadas para os meios de pagamento desejados).

---

## 📦 Instalação

1. Baixe os arquivos do plugin.
2. Mova a pasta `plantaja-pagarme-split` para dentro do diretório de plugins do seu WordPress:
   ```bash
   wp-content/plugins/
   ```
3. Acesse o painel administrativo do WordPress, vá em **Plugins** e clique em **Ativar** no plugin **PlantaJá Pagar.me Split**.

---

## ⚙️ Configuração

### 1. Configurações Administrativas do Pagar.me (WooCommerce)
Acesse **WooCommerce > Configurações > Pagamentos** e ative/configure as opções do gateway:
- **Chave Secreta (Secret Key):** Insira a chave secreta gerada no painel do Pagar.me (começando com `sk_test_...` ou `sk_live_...`).
- **Chave Pública (Public Key):** Insira a chave pública (começando com `pk_test_...` ou `pk_live_...`).
- **ID do Recebedor Padrão (Admin Recipient ID):** O ID da sua conta principal do Pagar.me que receberá a comissão do marketplace.

### 2. Configurações dos Vendedores (Dokan)
Para que a divisão ocorra, cada vendedor deve cadastrar seu próprio ID de recebedor do Pagar.me (`re_...`):
1. O vendedor deve acessar o seu painel do Dokan.
2. Ir nas configurações de perfil/pagamento.
3. Informar o seu **Pagar.me Recipient ID** correspondente ao ambiente ativo (Sandbox/Produção).

---

## 🔍 Solução de Problemas & Diagnósticos Comuns

Se você receber o erro **`action_forbidden`** ao processar pagamentos Pix ou Boleto no modo de testes:
- **Causa:** O recurso de Split para aquele meio de pagamento específico pode não estar ativo/homologado na sua conta no Pagar.me.
- **Resolução:** Certifique-se de que os IDs de recebedor (`re_...`) usados nos testes foram gerados no ambiente de testes (Sandbox) e que a equipe do Pagar.me habilitou o **Split via Pix/Boleto** no seu cadastro.

---

## 📄 Licença

Este plugin é de uso interno e confidencial da PlantaJá.
