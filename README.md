# AdeS Imóveis

Site estático da AdeS Imóveis (Belo Horizonte/MG): vitrine de imóveis à venda e para locação, com atendimento pelo WhatsApp.

Endereço: https://gustavodssilva1906.github.io/adesimoveis/

## Arquivos

| Arquivo | Função |
|---|---|
| `index.html` | Site completo (HTML, CSS, JavaScript e imagens embutidas) |
| `importar.php` | Lê o site atual da imobiliária e gera o `imoveis.json` |
| `.github/workflows/atualizar.yml` | Importa os dados e publica no GitHub Pages |

## Fluxo de dados

1. O GitHub Actions executa `importar.php`.
2. O importador lê `resultado.asp?filtro=V` (venda), `resultado.asp?filtro=L` (aluguel) e `detalhes.asp?id=N` em adesimoveis.com.br (sistema SIPI).
3. O resultado é gravado em `imoveis.json` e publicado junto com o `index.html`.
4. O navegador carrega o JSON. Se não conseguir, mostra uma cópia resumida dos imóveis à venda que está no `index.html`.

O `imoveis.json` é gerado a cada execução e não fica salvo no repositório. Não há banco de dados.

## Atualização

Agendamento diário (cron em UTC, cerca de 6h17 em Brasília):

```yaml
schedule: [{cron: '17 9 * * *'}]
```

Também roda a cada envio para a `main` e manualmente em **Actions > Atualizar site > Run workflow**.

## Funcionalidades

- Busca por tipo, cidade, bairro, quartos, valor e código, com busca avançada (banheiros, vagas, valor mínimo e área).
- Página de cada imóvel com carrossel de fotos, descrição, mapa e agendamento pelo WhatsApp.
- Favoritos salvos no navegador (`localStorage`).
- Layout para computador e celular.
- Evento `clique_whatsapp` no `dataLayer` (GTM/Pixel ainda não instalados).

## Dependências externas

WhatsApp (`wa.me`), Google Maps, Google Fonts, fotos em `corretorsipisistemas.com.br` e área do cliente em `admsipisistemas.com.br`.

## Manutenção

- **Verificar a importação:** o passo `php importar.php` usa `continue-on-error`, então a execução pode ficar verde mesmo com falha. Confira no log a quantidade de imóveis importados.
- **Falha na leitura:** o site pode ser publicado com a cópia resumida. Uma mudança no HTML do sistema SIPI pode exigir ajuste no importador.
- **Domínio próprio:** antes de apontar adesimoveis.com.br para este site, mova o sistema antigo para um subdomínio e atualize a variável `$base` no `importar.php`.
- **Número do WhatsApp:** constante `WHATS` no `index.html`.

## Testar localmente

Requer PHP com as extensões cURL e mbstring.

```bash
php importar.php
php -S localhost:8000
```
