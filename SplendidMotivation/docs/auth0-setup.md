# Configurar o Auth0 (Fase 1)

O login, o registo, o logout e a recuperação de password são feitos pelo **Auth0 Universal Login**.
A app só guarda o perfil local (tabela `users`, ligada pelo `auth0_id`). Este guia configura um tenant do zero
ou confirma um que já exista.

No fim, corre:

```bash
docker compose exec app php artisan auth0:verificar
```

Este comando diz o que está certo e o que falta, sem precisares de fazer login.

---

## 1. Aplicação "Regular Web Application" (login do site)

1. Em **Applications → Applications → Create Application**, escolhe **Regular Web Applications**. Nome: `Splendid Motivation (local)`.
2. No separador **Settings → Application URIs**, preenche:

   | Campo | Valor |
   | --- | --- |
   | Allowed Callback URLs | `http://lvh.me:8000/callback, http://localhost:8000/callback` |
   | Allowed Logout URLs | `http://lvh.me:8000, http://localhost:8000` |
   | Allowed Web Origins | `http://lvh.me:8000, http://localhost:8000` |

   > **Usa `http://lvh.me:8000` em desenvolvimento** (é o `APP_URL` do `.env.example`). `lvh.me` é um domínio
   > público que aponta para `127.0.0.1`, por isso não é preciso mexer no ficheiro `hosts`. Em `localhost`, o
   > Auth0 mostra sempre o ecrã "Authorize App", e com `lvh.me` (mais o passo 2.4) o login entra direto.
   > Abre o site sempre pelo endereço do `APP_URL`: o login volta para esse endereço e a sessão é desse domínio.

3. Guarda (**Save Changes**) e copia para o `.env`:

   ```dotenv
   AUTH0_DOMAIN=<Domain>            # ex.: splendid-dev.eu.auth0.com (sem https://)
   AUTH0_CLIENT_ID=<Client ID>
   AUTH0_CLIENT_SECRET=<Client Secret>
   ```

## 2. API (Bearer tokens para chamadas externas)

1. Em **Applications → APIs → Create API**, preenche:
   - Name: `Splendid Motivation API`
   - Identifier: `https://api.splendidmotivation.pt` (não se pode mudar depois)
   - Signing Algorithm: `RS256`
2. Põe no `.env`: `AUTH0_AUDIENCE=https://api.splendidmotivation.pt`
3. **Autoriza a aplicação do site na API.** Sem isto, o login falha no regresso ao site com o erro
   `Client "..." is not authorized to access resource server "https://api.splendidmotivation.pt"`:
   - abre a API → separador **Application Access**;
   - na linha da aplicação do passo 1, carrega em **Edit** e autoriza **User-delegated Access**;
   - deixa *Client Access* e *Anonymous Access* desligados (o login de utilizadores não precisa deles);
   - "0 / 0 permissions granted" é normal: a API não tem scopes, os papéis vão no claim do passo 4.
4. Em **APIs → Splendid Motivation API → Settings → Access Settings**, liga **Allow Skipping User Consent**
   e guarda. Em produção (domínio real) o utilizador deixa de ver o ecrã "Authorize App".

> **Ecrã "Authorize App" em `localhost`:** o login pede um token para esta API (o SDK do Laravel precisa de
> um access token JWT, que só existe com `audience`). Em `localhost` o Auth0 **mostra sempre** o pedido de
> consentimento. Carrega em **Accept**: o Auth0 guarda a autorização e não volta a perguntar a esse utilizador.
> Se carregares em *Decline* ou fechares o ecrã, voltas ao site com "Não foi possível iniciar sessão".
>
> A aplicação "<nome da API> (Test Application)" que o Auth0 cria sozinho não é usada pela app.

## 3. Papéis (admin e staff)

1. Em **User Management → Roles → Create Role**, cria dois papéis com estes nomes exatos: `admin` e `staff`.
   Quem não tem papel é cliente (`user`).
2. Atribui os papéis aos utilizadores da equipa em **User Management → Users → (utilizador) → Roles**.

## 4. Action "Post Login" (põe os papéis no token)

1. Em **Actions → Library → Create Action → Build from scratch**, preenche:
   - Name: `Adicionar papéis ao token`
   - Trigger: **Login / Post Login**
2. Cola este código e carrega em **Deploy**:

   ```js
   exports.onExecutePostLogin = async (event, api) => {
     const claim = 'https://splendidmotivation.pt/roles';
     const roles = event.authorization?.roles ?? [];

     api.idToken.setCustomClaim(claim, roles);      // sessão do site
     api.accessToken.setCustomClaim(claim, roles);  // Bearer token da API
   };
   ```

3. Em **Actions → Triggers → post-login**, arrasta a Action para o fluxo (entre *Start* e *Complete*) e carrega em **Apply**.

> O claim tem de coincidir com `AUTH0_ROLES_CLAIM` (por omissão `https://splendidmotivation.pt/roles`).
> O papel é lido em cada login. Se mudares o papel de alguém no Auth0, a mudança só conta a partir do login seguinte.

## 5. Registo e base de dados

- Em **Authentication → Database → Username-Password-Authentication**, confirma que **Disable Sign Ups** está **desligado**, para que o botão "Criar conta" funcione.
- Em **Settings → Advanced → Login Flow**, recomenda-se ativar **Identifier First**. É opcional.

## 6. Branding do Universal Login (ecrãs 2 · Login, 3 · Registo e 16 · Recuperar Password do Figma)

Em **Branding → Universal Login → Customization Options**:

| Opção | Valor (tokens do Figma) |
| --- | --- |
| Logo | `public/images/logo-splendid-simbolo.png` (precisa de um URL público; em local podes saltar este passo) |
| Primary color (botões) | `#FFFFFF` |
| Page background | `#000000` |
| Widget: background | `#0F0F0F` |
| Widget: border / input border | `#2E2E2E` |
| Input background | `#1A1A1A` |
| Body text | `#FFFFFF` |
| Links / secondary text | `#A3A3A3` |
| Button text (sobre o primário) | `#000000` |
| Font | Inter |
| Border radius dos botões e campos | 8 px (widget: 20 px) |

Em **Branding → Universal Login → Advanced Options → Text**, muda o idioma para **Português (Portugal)**
(Tenant Settings → Languages → Default `pt-PT`).

> A personalização total do HTML (Page Templates) exige um domínio personalizado no Auth0, por isso estes ecrãs ficam
> parecidos com o Figma, mas não iguais.

## 7. Aplicação Machine-to-Machine (o Admin muda papéis e desativa contas)

Sem isto, o login e o perfil funcionam na mesma. Só a gestão de utilizadores pelo Admin (`/api/v1/utilizadores`) é que precisa.

1. **Applications → Applications → Create Application → Machine to Machine Applications**. Nome: `Splendid Motivation (gestão)`.
2. Quando pedir a API, escolhe **Auth0 Management API** (não a "Splendid Motivation API") e marca estas permissões:
   `read:users`, `update:users`, `read:roles`, `create:role_members`, `delete:role_members`.
3. Copia para o `.env`:

   ```dotenv
   AUTH0_MANAGEMENT_CLIENT_ID=<Client ID da aplicação M2M>
   AUTH0_MANAGEMENT_CLIENT_SECRET=<Client Secret da aplicação M2M>
   ```

Com isto, quando o Admin muda o papel de alguém, a app também muda o *role* no Auth0, e a mudança mantém-se nos logins seguintes.
Desativar uma conta também a bloqueia no Auth0.

> A aplicação "<nome da API> (Test Application)" que o Auth0 cria sozinho **não** serve: está autorizada na tua API, não na Management API.

## 8. Verificar

```bash
docker compose exec app php artisan config:clear
docker compose exec app php artisan auth0:verificar
```

A seguir:

1. Abre http://lvh.me:8000 e carrega em **Criar conta**. Deve abrir o registo do Auth0.
2. Depois do registo voltas ao site e és enviado para **/completar-perfil** (NIF, telemóvel, termos).
3. O avatar aparece na navbar. **Terminar sessão** faz logout no Auth0 e volta à página inicial.

Para seres **admin**, atribui o papel `admin` ao teu utilizador no Auth0 (passo 3), faz logout e volta a entrar.

## Problemas comuns

| Sintoma | Causa |
| --- | --- |
| Erro 500 em todas as páginas: "`domain` must be configured" | Falta `AUTH0_DOMAIN` no `.env` (corre `config:clear` depois de mudar) |
| Volto ao site com "Não foi possível iniciar sessão" e o log diz `is not authorized to access resource server` | A aplicação não tem *User-delegated Access* na API (passo 2.3) |
| Volto ao site com "Não foi possível iniciar sessão" e o log diz `access_denied: User did not authorize the request` | O ecrã "Authorize App" foi recusado ou fechado: volta a entrar e carrega em **Accept** (passo 2) |
| "Callback URL mismatch" no Auth0 | O `APP_URL` + `/callback` não está em Allowed Callback URLs |
| Depois do logout aparece um erro do Auth0 | O `APP_URL` não está em Allowed Logout URLs |
| Entro sempre como cliente | A Action do passo 4 não está no fluxo *post-login*, ou o papel não foi atribuído |
| "Criar conta" abre o ecrã de login | Sign ups desligados na base de dados (passo 5) |
| O Admin muda um papel e recebe 503 "Não foi possível atualizar a conta no Auth0" | Falta a aplicação M2M ou as permissões (passo 7). O `auth0:verificar` diz qual |
| "Alterar password" mostra erro | `AUTH0_DB_CONNECTION` não é o nome da base de dados do Auth0 (Authentication → Database) |
