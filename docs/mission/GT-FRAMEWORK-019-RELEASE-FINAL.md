# GT-FRAMEWORK-019-RELEASE-FINAL — I18n v0.1.0

> **Retomada:** Packagist homologado (GT-FRAMEWORK-019-RELEASE-HOMOLOGACAO, 21/12/2026). Um consumidor limpo instalou `gouveatech/i18n` 0.1.0 só pelo Packagist, com source e dist `07a7b94` e árvore idêntica à tag. Exemplo, homologação (58 verificações com intl, 52 sem), opcionais reais, `validate` e `audit` passaram em PHP 8.1 e 8.5, nos dois modos de autoload. Ver a seção final.
> **Decisões fechadas:** release criada pelo workflow `Release` com o `GITHUB_TOKEN` do repositório; a tag nunca é movida; o cadastro no Packagist foi feito pelo proprietário.
> **Bloqueio:** o inventário ADM (`docs/inventario/CATALOGO-APLICATIVOS-GOUVEATECH.md`) está reservado pelo Capivara (GT-FRAMEWORK-020-RELEASE, até 22/12/2026 09:25). A seção 17 ainda diz "Packagist pendente".
> **Próximo passo:** quando a reserva expirar ou for liberada, atualizar a seção 17 para "publicado e homologado" com as evidências da seção final. O pacote em si não tem pendência.

**Veredito: APROVADO, PUBLICADO NO GITHUB E NO PACKAGIST, HOMOLOGADO.**
Nenhum defeito novo foi encontrado. Esta missão não alterou `src/`, `examples/` nem `composer.json`.

## Base e governança

- **Base aprovada:** `4357db30989bb39d914753b51a34c608eb230c19`, auditoria GT-FRAMEWORK-019-AUDIT, CI 50926925889 com 29/29.
- **Preflight:** `gt_governanca.py inicio` com reserva de `claudinho`; git-guard `pre-commit`/`pre-push` ativos, sem `core.hooksPath`. Árvore limpa, `origin/main` igual ao HEAD local e nenhuma tag local ou remota.
- **Credenciais:** nenhuma credencial local foi lida. A release usou o `GITHUB_TOKEN` do próprio workflow. Nenhum force push foi feito e a tag não foi movida.
- **Documentos validados:**
  - `LICENSE` MIT (`Copyright (c) 2026 Angelo Gouvea`);
  - `composer.json` com `require` apenas `php >=8.1 <8.6`, sem dependência obrigatória de runtime e sem campo `version` (a versão vem da tag);
  - `README.md` e `CHANGELOG.md` atualizados no preparo.

## Commits, tag e release

| Item | Valor |
| --- | --- |
| Preparo | `07a7b946516234e3d630c06aab62e2d47717c406`: CHANGELOG datado (`## 0.1.0 - 2026-12-21`), linha de status no README, workflow `Release`, `scripts/release-homologation.php` e sua execução no `consumer-check`. `git diff 4357db3 07a7b94 -- src examples composer.json` vazio. |
| CI do preparo | [50929247333](https://github.com/gouveatech/i18n/actions/runs/50929247333): **29/29** (qualidade PHP 8.1–8.5 × Ubuntu/Windows × com/sem intl; consumidor isolado PHP 8.1/8.5 × Ubuntu/Windows × com/sem intl, agora executando a homologação completa; Code Audit e `git-meta`). |
| Tag | `v0.1.0`, anotada, tagger `Angelo Gouvea <256850759+angelogouvea-lab@users.noreply.github.com>`. Objeto `787af4351726d31953498fb80fd4be5631905326`, alvo `07a7b946516234e3d630c06aab62e2d47717c406`. Conferida por `git ls-remote` (`refs/tags/v0.1.0^{}`) e pela API (`object.type = tag`). |
| GitHub Release | https://github.com/gouveatech/i18n/releases/tag/v0.1.0, "GouveaTech I18n 0.1.0". Não é rascunho nem pré-release; notas extraídas do `CHANGELOG.md`. Criada pelo workflow `Release`, run [50930098019](https://github.com/gouveatech/i18n/actions/runs/50930098019), que exige tag anotada e seção correspondente no changelog. |
| Packagist | https://packagist.org/packages/gouveatech/i18n, cadastrado pelo proprietário depois da release (na missão de release estava em 404). Homologado na seção final. |

## Distribuição

- **ZIP público:** `https://github.com/gouveatech/i18n/archive/refs/tags/v0.1.0.zip`, com SHA-256 `b2c274644c188218f8d6e02b93a201f042e9cd974618f7d44e0a1f755d33aa45`. O comentário do ZIP (commit embutido) é `07a7b946516234e3d630c06aab62e2d47717c406`, igual ao alvo da tag.
- **Conteúdo:** 65 entradas: `src/`, `examples/` (exemplo e catálogos PHP/JSON), `docs/` (`AI.md`, `API.md`, `INTEGRATION.md`, `ai/`), `composer.json`, `README.md`, `CHANGELOG.md`, `LICENSE`, `SECURITY.md`, `THREAT-MODEL.md` e `ARCHITECTURE.md`.
- **Exclusões (`export-ignore`) respeitadas:** nenhum `tests/`, `scripts/`, `.github/`, `docs/mission`, `vendor/`, `composer.lock`, configuração de PHPUnit/PHPStan, `.phpstan-cache`, `.phpunit.cache` ou `.gt-agentes`.
- **Runtime:** sem dependências obrigatórias. No consumidor só com o ZIP, `vendor/gouveatech` contém apenas `i18n`.

## Homologação da release

Consumidor limpo em diretório temporário. A **URL pública do ZIP é a única fonte** do pacote (repositório `package`, sem `path` nem VCS, `minimum-stability: stable`). `composer validate --strict` deu válido e `composer audit --locked` online não teve avisos, tanto só com o i18n quanto depois de instalar as integrações opcionais do Packagist.

`scripts/release-homologation.php` usa só a API pública contra o pacote instalado. Rodou 8 vezes no Windows: PHP 8.5.13 e 8.1.25 × autoloader PSR-4 padrão e classmap autoritativo × com e sem intl.

| Modo | Resultado |
| --- | --- |
| com `ext-intl` | 58 verificações, 0 falhas, nas 4 combinações |
| sem `ext-intl` | 52 verificações, 0 falhas, nas 4 combinações (exceções tipadas conferidas) |
| Exemplo distribuído `examples/basic.php` | `Olá, Ada!`, `Você tem 2 itens.`, `Hello, Grace!` nas 8 combinações |
| Opcionais ausentes | Core, Validator, MVC, Money e Multitenant ausentes; o adaptador Core não é carregado pelo uso comum, nas 8 combinações |

| Área | Evidência |
| --- | --- |
| Autoload | as 11 classes públicas resolvem por PSR-4 e pelo classmap autoritativo |
| Catálogos | JSON e PHP; segmento numérico `errors.404`; análise única por loader; JSON com membro duplicado e array recusados; locale com `../` recusado |
| Interpolação | passada única (`{name}` como valor não expande); placeholder desconhecido preservado; parâmetro inválido recusado |
| Fallback | locale padrão; `zh-Hant-TW` → `zh-Hant` (tradicional); `zh-CN` → `zh`; cadeia exata; chave ausente devolve a chave ou lança `MissingTranslationException`; ciclo recusado; normalização BCP 47 |
| Accept-Language | qualidade e ordem; exclusão `q=0`; mesmo idioma (`pt-PT` → `pt-BR`); `*`; cabeçalho malformado ou acima de 8.192 bytes usa o padrão |
| Pluralização (intl) | `1 item` / `3 itens` em pt-BR; ICU `=0`, `one`, `other` com `1,000 files` |
| Formatação (intl) | `1.234,568`; `12.5%`; moeda float; data longa pt-BR; fuso `CEST` às 10:00 |
| Precisão monetária (intl) | `12,345,678,901,234,567,890.12 USD`; JPY escala 0; BHD escala 3 negativo; agrupamento indiano; escala divergente recusada |
| Sem intl | `plural`, `number`, `percent`, `currency`, `date` e `ExactMoneyFormatter` lançam `IntlExtensionRequiredException`; `translate` de entrada plural funciona |
| Isolamento de locale | escopos aninhados restauram; restauração após exceção; duas Fibers intercaladas (`pt-BR`/`es-ES`) sem vazamento; contexto por instância |
| Integrações sem os pacotes | `ValidatorMessages` (com `min.string`/`min.string.one`), `TemplateTranslations` (texto sem escape), `TenantLocaleScope` (dois tenants, tenant desconhecido recusado, contexto restaurado) |

Integrações opcionais com os pacotes reais do Packagist instalados no mesmo consumidor (`core`, `validator`, `mvc`, `money` e `multitenant` ^0.1.0), com e sem intl:

- **Core:** `I18nServiceProvider` em duas unidades de trabalho `runInScope`, cada uma com seu locale, sem vazamento.
- **Validator:** mensagens pt-BR reais, inclusive `min:2`.
- **MVC:** `ViewRenderer` escapa `<script>` na saída do template.
- **Multitenant:** `TenantId::fromText` mapeado para `pt-BR` e restaurado.
- **Money:** `Money::of('1234567.89','BRL')` formatado como `1.234.567,89 BRL`; sem intl, exceção tipada.

Também passaram o consumidor isolado do repositório (`scripts/consumer-check.php`, `git archive` de `07a7b94`), local em PHP 8.5 com e sem intl, e os 8 jobs de consumidor do CI 50929247333.

**Reaproveitamento de evidência:** o código funcional da tag é idêntico ao da base auditada (`src/`, `examples/` e `composer.json` sem diferença). A matriz completa de testes, PHPStan e auditoria da GT-FRAMEWORK-019-AUDIT (CI 50926925889, 29/29) continua válida e foi repetida no CI do preparo (29/29).

## Qualidade e auditoria

- Lint dos scripts novos em PHP 8.5 e 8.1: sem erros. O YAML do workflow `Release` foi validado.
- Code Audit `scan --changed`: 0 achados. `git-meta` em `origin/main..HEAD` e no histórico completo da tag (12 commits): 0 achados, todos com a identidade Angelo Gouvea.

## Packagist

Na missão de release o pacote não estava cadastrado. O proprietário fez o cadastro manual de `https://github.com/gouveatech/i18n`, e a homologação pública está na seção final.

## Governança

- O inventário oficial (`docs/inventario/CATALOGO-APLICATIVOS-GOUVEATECH.md`, repositório ADM) foi atualizado com reserva, com o estado real: publicado no GitHub e aguardando Packagist.
- Os diretórios temporários do ZIP e dos consumidores foram removidos ao final.

## Homologação pelo Packagist (GT-FRAMEWORK-019-RELEASE-HOMOLOGACAO)

- **Disponibilidade:** `https://packagist.org/packages/gouveatech/i18n` responde 200.
- **Metadados** (`repo.packagist.org/p2/gouveatech/i18n.json`): uma versão, `v0.1.0` (normalizada `0.1.0.0`, estável). Source e dist apontam para `07a7b946516234e3d630c06aab62e2d47717c406`; dist ZIP em `api.github.com/repos/gouveatech/i18n/zipball/07a7b94…`; `require` só `php >=8.1 <8.6`.
- **Tag:** continua `787af4351726d31953498fb80fd4be5631905326` → `07a7b946516234e3d630c06aab62e2d47717c406`, conferida por `git ls-remote`; não foi tocada.
- **Consumidor:** diretório temporário com `composer.json` **sem nenhuma entrada `repositories`** (só packagist.org), `minimum-stability: stable`, sem aliases. Rodou `composer require gouveatech/i18n:0.1.0`.
- **Instalação:** `vendor/composer/installed.json` registra a versão `v0.1.0`, source e dist `07a7b94…`, `installation-source: dist`. `vendor/gouveatech` contém só `i18n`.
- **Integridade:** os 46 arquivos instalados têm SHA-256 idêntico ao `git archive v0.1.0`. O pacote traz só `src/`, `examples/`, `docs/`, `composer.json` e os documentos `README`, `CHANGELOG`, `LICENSE`, `SECURITY`, `THREAT-MODEL` e `ARCHITECTURE`.
- **Composer:** `composer validate --strict` válido e `composer audit --locked` online sem avisos, tanto só com o i18n quanto com as integrações opcionais.

| Execução (Windows) | Resultado |
| --- | --- |
| `scripts/release-homologation.php`, PHP 8.5.13 e 8.1.25 × autoloader padrão e classmap autoritativo (31 classes no classmap) | com intl: **58 verificações, 0 falhas** nas 4 combinações; sem intl: **52 verificações, 0 falhas** nas 4 combinações, com `IntlExtensionRequiredException` conferida |
| Exemplo distribuído `vendor/gouveatech/i18n/examples/basic.php` | `Olá, Ada!`, `Você tem 2 itens.`, `Hello, Grace!` nas 8 combinações |
| Opcionais ausentes | Core, Validator, MVC, Money e Multitenant não instalados; o adaptador Core não é carregado pelo uso comum, nas 8 combinações |
| Integrações opcionais reais do Packagist (`core`, `validator`, `mvc`, `money`, `multitenant` v0.1.0), PHP 8.5 e 8.1, com e sem intl | Core: duas unidades `runInScope` isoladas; Validator: mensagens pt-BR com `min:2`; MVC: `<script>` escapado na saída; Multitenant: `TenantId` mapeado e contexto restaurado; Money: `1.234.567,89 BRL` com intl e exceção tipada sem intl |

- **Defeitos:** nenhum. A auditoria concluída não foi repetida, e o código instalado é byte a byte o da tag homologada no CI 50929247333 (29/29).
- **Limpeza:** o consumidor temporário e os arquivos de comparação foram removidos.
- **Inventário:** a atualização da seção 17 foi recusada pelo `gt_governanca.py reservar` e pelo `pre-commit` do git-guard, porque o arquivo está reservado pelo Capivara (GT-FRAMEWORK-020-RELEASE). A edição local foi desfeita (arquivo idêntico ao HEAD, sem commit) para não sobrepor trabalho de outro agente. A seção 17 segue com o estado da release (GitHub publicado, Packagist pendente) até ser atualizada depois da reserva.
