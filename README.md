# Nota de corte · ES Concursos

Site publicado em **notadecorte.esconcursos.com.br** (Hostinger).

## Atualização automática
Tudo o que chega na branch `main` é publicado sozinho no site pelo GitHub Actions
(`.github/workflows/publicar-site.yml`), por FTP:

- Antes de enviar, o código PHP é conferido; se houver erro, nada é enviado.
- Só vão os arquivos que mudaram. O processo **só envia** (cria ou substitui): nunca apaga nada no servidor.
- Nunca são enviados: `uploads/`, `capas/`, `config.php`, `inc/config.php`, `.env` e `instalar.php`.

### Segredos (Settings › Secrets and variables › Actions)
| Nome | Valor |
|---|---|
| `FTP_SERVIDOR` | `82.25.67.104` |
| `FTP_USUARIO` | `u128975241.notadecorte.esconcursos.com.br` |
| `FTP_SENHA` | senha da conta FTP deste site |

> Este repositório é **público**: não coloque senhas no código. Elas ficam só nos segredos acima.
