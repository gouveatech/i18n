# GT-FRAMEWORK-019-AUDIT — Auditoria independente de internacionalização

## Retomada

- **Feito e provado:** auditoria de `gouveatech/i18n` 0.1.0 candidata a partir da base `1c02a56`. Foram encontrados e corrigidos 10 defeitos de código e 1 lacuna de verificação no CI. Cada correção tem regressão, e as 11 regressões ligadas a defeitos reprovam na base. Testes, PHPStan e o consumidor isolado passam em PHP 8.1 e 8.5, com e sem `ext-intl`.
- **Decisões fechadas:** catálogos são de confiança (PHP é código); a biblioteca não sanitiza HTML; Fiber filha começa sem locale; locale sem dados ICU é recusado explicitamente, sem fallback silencioso.
- **Bloqueio atual:** nenhum.
- **Próximo passo:** decisão do proprietário sobre a publicação estável. Não foi criada tag, GitHub Release ou cadastro no Packagist.

## Escopo e método

- **Base auditada:** `1c02a56c11844f07eb54e710611c0b1ae2398c02`, candidata desenvolvida pelo Capivara. Árvore limpa e alinhada com `origin/main` no início.
- **Preparação:** governança com `gt_governanca.py inicio`, reserva dos arquivos e git-guard ativo (`pre-commit` e `pre-push`).
- **Leitura:** todo o `src/` (cerca de 1.400 linhas), os 23 testes originais, exemplo, CI, `.gitattributes`, documentação e relatório `GT-FRAMEWORK-019.md`.
- **Contratos conferidos contra os pacotes publicados:** Validator v0.1.0 (gramática de chaves de mensagem), MVC v0.1.0 (`ViewRenderer` e contexto de template), Money v0.1.0 (`decimal()`, `currency()->code()`, `minorUnit()`), Multitenant v0.1.0 (`TenantId`) e Core v0.1.0.
- **Sondagens adversariais** em scripts temporários fora do repositório, antes de escrever as regressões, com e sem intl e com `intl.use_exceptions=1`.
- **Prova das regressões:** os testes da auditoria rodaram contra o `src/` da base, extraído com `git archive 1c02a56 src`, sem alterar a árvore de trabalho.

## Defeitos encontrados e corrigidos

| ID | Severidade | Defeito | Evidência na base | Correção |
|---|---|---|---|---|
| A-01 | Alta | `AcceptLanguageNegotiator` não cumpria o README ("then the first configured locale with the same language") | `resolve('pt-PT', ['en-US','pt-BR'], 'en-US')` retornava `en-US`; `resolve('pt-BR', ['en-US','pt'], …)` retornava `en-US` | Terceiro nível de correspondência, por mesmo idioma, depois de exato ou prefixo e antes de `*`. A ordem é qualidade, depois posição no cabeçalho, depois nível, depois ordem configurada. `q=0` de um intervalo correspondente nunca é furado, e um intervalo `q=0` não seleciona por idioma. |
| A-02 | Alta | Segmentos de chave só com dígitos eram impossíveis, embora `assertKey` aceite `errors.404` | `new Catalog('en','errors',['http'=>['404'=>…]])` → `InvalidCatalogException` (o PHP converte `"404"` em int) | Chaves int são normalizadas para texto e validadas pela mesma gramática; `flatten` trata chaves int. |
| A-03 | Alta | `ValidatorMessages` não conseguia fornecer o par `min.string` / `min.string.one` do Validator (plurais eram descartados) | O catálogo `{"min":{"string":{"one":…,"other":…}}}` virava só `['required'=>…]` | Mapa plural expandido para `path` (forma `other`) e `path.<categoria>`. Testado com o Validator real: `min:2`, `min:8` e `min:1`. |
| A-04 | Alta | A cadeia de fallback pulava pais de escrita e região: `zh-Hant-TW` caía em `zh` (simplificado) | `chain('zh-Hant-TW')` = `[zh-Hant-TW, zh, en-US]`; a tradução devolvia o texto simplificado | Pais por truncamento progressivo (`zh-Hant-TW` → `zh-Hant` → `zh`). Sequências de extensão (`-u-…`) são descartadas inteiras. |
| A-05 | Média | Catálogo JSON ambíguo aceito em silêncio: membro duplicado (fica o último), array virando chaves numéricas, raiz em lista | `{"a":"x","a":"y"}` → `a = "y"` sem erro | Varredura de tokens após `json_decode`: recusa nomes repetidos (inclusive por escape, como `a`), arrays e raiz que não seja objeto. |
| A-06 | Média | Normalização com caixa errada em variantes e extensões (`ar-EG-u-NU-Latn`), divergindo do nome de diretório canônico | `normalize('ar-EG-u-nu-latn')` = `ar-EG-u-NU-Latn` | Caixa BCP 47 por posição: escrita só na posição 1, região na 1 (ou na 2 após escrita), o resto em minúsculas. |
| A-07 | Média | Data com fuso por abreviação (`CEST`), um `DateTimeZone` válido do PHP, não formatava | `dateTime(new DateTimeImmutable(…, new DateTimeZone('CEST')), …)` → `IntlFormattingException` (`No such time zone`) | Identificador de região mantém as regras de horário de verão; offsets e abreviações usam `GMT±hh:mm` do próprio valor. |
| A-08 | Alta (CPU) | `FileCatalogLoader` relia e reprocessava o arquivo em toda consulta, inclusive em chaves ausentes | 200 `translate()` com JSON de 900 KB: 4.788 ms (ausentes: 2.535 ms). Na regressão (4.000 consultas): 62,7 s | Cache por instância só de catálogos existentes, com memória limitada aos arquivos da raiz e ausências não memorizadas. Depois da correção: 32 ms para as mesmas 200 chamadas. |
| A-09 | Baixa | `TenantLocaleScope` vazava `TypeError` quando o resolvedor devolvia algo que não é texto | Resolvedor retornando `5` → `TypeError` em `LocaleContext::run()` | Resultado verificado e recusado com `TenantLocaleUnavailableException`. |
| A-10 | Média | Com `intl.use_exceptions=1` uma `IntlException` crua escapava do contrato tipado | Padrão ICU inválido → `IntlException` em vez de `InvalidCatalogException` | `MessageFormatter`, `Locale`, `ResourceBundle` e as chamadas de `NumberFormatter`/`IntlDateFormatter` passam a encapsular a exceção como `InvalidCatalogException` ou `IntlFormattingException`, preservando a original em `getPrevious()`. |
| A-11 | Média (verificação) | O CI podia passar sem rodar verificações essenciais | A regressão de symlink era pulada onde o symlink falhava; testes de intl caíam no ramo "sem intl" se a extensão não carregasse; sem-intl só em PHP 8.5/Ubuntu; consumidor isolado ausente do CI. Na primeira execução da matriz nova, a trava provou o risco: no Ubuntu, PHP 8.1–8.4, `extensions: intl-` do setup-php deixa a intl carregada (anotação: `ext-intl loaded`, `conf.d` ativo); os jobs "sem intl" rodariam com intl | `phpdismod` explícito no Linux e um passo que reprova o job se o estado da intl divergir da matriz; `GT_I18N_EXPECT_INTL` (o teste também reprova se o ambiente divergir); `GT_I18N_REQUIRE_SYMLINKS=1` no Ubuntu transforma o pulo em falha; matriz PHP 8.1–8.5 × Ubuntu/Windows × com/sem intl; job `consumer`; regressão nova para diretório de locale em symlink. |

### Prova das regressões contra a base

O comando `phpunit --bootstrap <base>/bootstrap.php tests/Audit`, com o `src/` de `1c02a56` e `ext-intl`, deu 17 testes, 4 erros e 7 falhas. As 11 regressões ligadas a A-01…A-10 reprovam na base:

- **Erros:** dígitos (A-02), `CEST` (A-07), resolvedor de tenant (A-09) e `IntlException` (A-10).
- **Falhas:** negociação (A-01), Validator (A-03), cadeia (A-04), JSON ambíguo (A-05), caixa BCP 47 (A-06), análise única (A-08) e desempenho (62,7 s contra o limite de 10 s).

Os outros 6 testes de `tests/Audit` cobrem comportamentos que já estavam corretos (limites de cabeçalho, interpolação, Fibers, MVC, Money e formatação) e passam na base. A-11 é provado pelas travas: com `GT_I18N_EXPECT_INTL=1` sem intl, a suíte reprova; com `GT_I18N_REQUIRE_SYMLINKS=1` onde não há symlink, também.

## Verificado e correto na candidata (sem defeito)

- **Path traversal:** locale, domínio e chave são validados por gramáticas ASCII ancoradas (`/D`). O caminho é canônico e confinado à raiz, e symlinks diretos de arquivo e de diretório de locale são recusados. Nomes de dispositivo do Windows (`nul`, `con`, `aux`, `com1`…) devolvem `null`.
- **Limites:** 4 MiB, 10.000 entradas, 32 níveis, 64 KiB por mensagem, 128 parâmetros e 256 KiB de parâmetros, com bordas testadas (128 aceitos, 129 recusados). O JSON é lido com teto de bytes.
- **Fallback circular:** ciclos são recusados na construção da configuração.
- **Interpolação:** passada única, sem expansão recursiva (`{a}` com valor `{b}` não expande), e só escalares finitos e UTF-8 válido.
- **HTML:** a biblioteca não escapa nem sanitiza, e isso está documentado. O teste MVC prova que o template escapa na saída (`<script>` vira `&lt;script&gt;`).
- **Fibers:** pilhas isoladas por objeto e por Fiber, intercalação com `suspend`/`resume` correta, restauração em exceção, e Fiber filha começa sem locale.
- **Core:** `LocaleContext` e `Translator` são `SCOPED`, então escopos diferentes recebem instâncias diferentes, sem vazamento entre requisições.
- **Accept-Language:** limites de 8.192 bytes e 64 itens, `q` conforme RFC 9110 (`q=1.001` é recusado, `Q` maiúsculo é aceito), NBSP não é aceito como espaço, e `*;q=0` funciona.
- **Moeda exata:** sem float; agrupamento indiano (`1,23,45,678.90`); dígitos arábico-índicos; escalas 0 (JPY), 2 e 3 (BHD); separadores iguais aos do `NumberFormatter` em `ar-EG`, `de-CH`, `fr-FR`, `hi-IN` e `pt-BR`.
- **Sem intl:** tradução e interpolação funcionam. Plural e formatação lançam `IntlExtensionRequiredException`, comprovado por teste nos dois modos.
- **Opcionais:** Core, Validator, MVC, Multitenant e Money não são instalados no consumidor e não são carregados pelo uso comum, nem com classmap autoritativo.

## Garantias da biblioteca × responsabilidades da implantação

| A biblioteca garante | A implantação é responsável por |
|---|---|
| Validar identificadores, confinar caminhos à raiz, recusar symlinks diretos e limitar tamanho e profundidade | Raiz de catálogos sem escrita por principal não confiável. O PHP não oferece `openat` portátil, então uma troca entre o `realpath` e a leitura é uma janela que só um atacante com escrita na raiz explora |
| Recusar JSON ambíguo | Revisar catálogos PHP: são código executável de confiança, e o PHP não detecta chave duplicada em array literal |
| Texto validado em UTF-8, sem interpretação de HTML | Escapar na saída conforme o contexto (HTML, atributo, URL, JS) |
| Locale por escopo, Fiber e instância | Uma instância de contexto por escopo de execução, sem promover o serviço a singleton |
| Mapear tenant para locale de forma explícita | Estabelecer e autorizar o tenant antes de chamar `TenantLocaleScope` |
| Cache de catálogos por instância de loader | Criar um loader novo para recarregar catálogos editados em workers de longa duração |

## Limitações técnicas reais (não são defeitos)

- O `ExactMoneyFormatter` coloca sempre o código ISO depois do valor; não reproduz a posição nem o símbolo local da moeda (contrato documentado).
- Locales sem dados ICU (por exemplo `en-BR`) recusam formatação com `IntlFormattingException`. A tradução por catálogo desses locales funciona.
- Mapa com chaves que são todas categorias plurais é plural por definição (um namespace com só `one`/`two` exige `other`). Documentado.
- `strtolower` dependente de locale no PHP 8.1 não foi reproduzível: o locale turco não existe nesta máquina e todas as entradas já são ASCII validado antes da conversão.
- Os resultados de formatação dependem da versão do ICU instalada; os testes usam saídas estáveis entre versões.

## Homologação

| Verificação | Resultado |
|---|---|
| PHPUnit, PHP 8.5.13, sem intl | 42 testes, 112 asserções; 2 pulados (symlink indisponível no Windows local; no CI Ubuntu é obrigatório) |
| PHPUnit, PHP 8.5.13, com intl (`GT_I18N_EXPECT_INTL=1`) | 42 testes, 139 asserções |
| PHPUnit, PHP 8.1.25, sem e com intl | 42/112 e 42/139 |
| PHPStan nível max, sem baseline | sem erros |
| `composer validate --strict` | válido |
| `composer audit --locked` (online) | nenhum aviso |
| Lint (PHP 8.5 e 8.1) | aprovado |
| Exemplo executável | aprovado nos dois modos |
| Consumidor isolado (`scripts/consumer-check.php`, `git archive` do HEAD) | aprovado em PHP 8.5 e 8.1, com e sem intl, com autoloader padrão e com classmap autoritativo; instala só `gouveatech/i18n` |
| Code Audit `scan` (alterados e repositório inteiro, `--fail-on low`) | 0 achados |
| `git-meta` | 0 achados |

## Commits e CI

- `755ef69`: correções, regressões, CI e documentação.
- `85c98e5`: o passo de diagnóstico tinha `: ` num escalar YAML simples, e o workflow não era interpretado (run 50922929258 sem jobs). Erro meu, corrigido com bloco literal e validado com PyYAML.
- `3ba6898`: anotação do estado da intl por job (os logs de job não são públicos). Com ela, o run 50924518961 mostrou `ext-intl loaded` nos jobs "sem intl" do Ubuntu, PHP 8.1–8.4.
- `519a9ad`: `phpdismod` explícito e verificação reprovando divergência. Run 50925907693: **29/29 jobs aprovados**:
  - qualidade: PHP 8.1–8.5 × Ubuntu/Windows × com/sem intl (20 jobs);
  - consumidor isolado: PHP 8.1 e 8.5 × Ubuntu/Windows × com/sem intl (8 jobs);
  - Code Audit com `git-meta`.
  As 28 anotações conferem `expected = loaded` em todos os jobs da matriz.
- O commit deste relatório recebe o CI final registrado no fechamento da missão.
- Identidade única `Angelo Gouvea <256850759+angelogouvea-lab@users.noreply.github.com>`, sem coautoria.
- Dependências de desenvolvimento adicionadas só para os testes de integração reais: `gouveatech/validator`, `mvc`, `money` e `multitenant` ^0.1.0. O runtime continua sem dependências obrigatórias.

## Veredito técnico

**APROVADA para publicação estável como v0.1.0, a partir do SHA que contém este relatório, condicionada ao CI verde dele.** A candidata original tinha 10 defeitos reproduzíveis, quatro de severidade alta (negociação contrária ao README, chaves numéricas impossíveis, integração com Validator incompleta, fallback de escrita errado) e um de CPU (reprocessamento do catálogo a cada consulta). Tinha também uma lacuna de CI que fazia os jobs "sem intl" do Ubuntu, PHP 8.1–8.4, rodarem com intl. Todos foram corrigidos com regressão, e os testes ligados a defeitos reprovam na base. Não restam defeitos corrigíveis conhecidos. As limitações listadas são de plataforma ou de contrato documentado.

A publicação (tag, GitHub Release e Packagist) não foi feita e depende de autorização do proprietário.

## Observações de ambiente

- Para validar o YAML do workflow localmente instalei o pacote `pyyaml` no Python do usuário (`pip install pyyaml`). Não altera nenhum repositório.
- O PHP 8.1 local não carrega openssl. O consumidor isolado em 8.1 usou um `php.ini` temporário, na área de rascunho da sessão, com openssl, curl e zip.
