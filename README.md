# Books Scraper

Coleta os livros do [Books to Scrape](https://books.toscrape.com), salva em MySQL e expõe os dados por uma API REST em Laravel 13.

- Coleta título, preço, estoque, avaliação, categoria e URL dos 1000 livros, percorrendo as 50 páginas do catálogo.
- A coleta é disparada por `POST /scrape`, roda em segundo plano e tem o progresso em `GET /scrape/{id}`.
- Rodar de novo não duplica livros. Mudança de preço atualiza o livro e entra no histórico de preços.
- A API tem listagem paginada com filtros (categoria, faixa de preço, avaliação mínima), busca por ID, histórico de preços e lista de categorias.
- Tudo sobe com um comando via Docker Compose, e há testes automatizados com Pest.

## Como rodar

Requisitos: Docker com Docker Compose e a porta `8080` livre.

```bash
git clone <url-do-repositório> books-scraper
cd books-scraper
cp .env.example .env
docker compose up -d --build
```

Não há outro passo. Na primeira subida, o container `app` instala as dependências do Composer, gera a `APP_KEY` e roda as migrations; partindo de um clone limpo, levou cerca de 3 min 30 s até tudo ficar saudável. O `nginx` e o `worker` só sobem depois que o `app` fica saudável. A API responde em `http://localhost:8080`. Para usar outra porta, troque `APP_PORT` no `.env`.

| Serviço | Papel |
|---|---|
| `app` | PHP 8.4-FPM com a aplicação |
| `nginx` | Servidor HTTP na porta `8080` |
| `worker` | `php artisan queue:work`, que executa a coleta |
| `mysql` | MySQL 8.4 com o banco `books` e o banco `testing`, usado pelos testes |
| `redis` | Fila dos jobs e lock do `POST /scrape` |

**Testes**

```bash
docker compose exec app php artisan test
```

Os testes rodam no banco `testing`, separado do banco da aplicação e criado automaticamente na primeira subida do MySQL. Eles nunca acessam a internet (`Http::preventStrayRequests()`): as páginas do site vêm de fixtures HTML reais em `tests/Fixtures/`.

**Logs e depuração**

```bash
docker compose logs -f app worker
```

Os logs vão para a saída dos containers (`LOG_CHANNEL=stderr`). Um livro que falha na coleta aparece ali com a URL e o motivo. O `.env.example` vem com `APP_DEBUG=false`, para que erros não exponham caminhos, classes e SQL nas respostas. Para ver o stack trace na resposta durante o desenvolvimento, basta mudar para `true` no `.env`.

## Usando a API

Todas as respostas são JSON, inclusive os erros. As rotas não têm prefixo `/api`.

| Método | Rota | Descrição |
|---|---|---|
| `POST` | `/scrape` | Dispara a coleta. `202` com o id; `409` se já houver uma coleta pendente ou rodando |
| `GET` | `/scrape/{id}` | Status, progresso, contadores, datas e erro da coleta |
| `GET` | `/books` | Lista paginada com filtros |
| `GET` | `/books/{id}` | Detalhe do livro |
| `GET` | `/books/{id}/price-history` | Histórico de preços do livro, do mais antigo ao mais recente |
| `GET` | `/categories` | Categorias em ordem alfabética, com o `slug` usado no filtro |

Parâmetros de `GET /books`, todos opcionais:

| Parâmetro | Regra |
|---|---|
| `category` | slug de uma categoria existente (ex.: `poetry`) |
| `min_price`, `max_price` | número com até 2 casas, `>= 0`; `max_price >= min_price` quando os dois vêm; limites inclusivos |
| `min_rating` | inteiro de 1 a 5 (inclusivo) |
| `per_page` | inteiro de 1 a 100 (padrão 20) |
| `page` | inteiro `>= 1` |

**Collection do Postman.** Importe [`docs/books-scraper.postman_collection.json`](docs/books-scraper.postman_collection.json) (o formato também abre no Insomnia, Bruno e Hoppscotch). São três pastas:
- **Coleta:** o `POST /scrape` guarda o id da coleta na variável `scrapeId`, que o "Acompanhar coleta" usa.
- **Livros:** os filtros estão listados, desativados, na aba Params, e há um exemplo com o filtro combinado.
- **Erros:** os casos de `422` e `404`.

Se trocar a porta, ajuste a variável `baseUrl`. A collection serve para explorar a API; os testes automatizados são os do Pest.

Os exemplos abaixo usam `curl`. No Windows PowerShell 5.1, `curl` é um alias de `Invoke-WebRequest` e não aceita essas opções: use `curl.exe` no lugar.

**Disparar a coleta e acompanhar**

```bash
curl -i -X POST http://localhost:8080/scrape
```
```http
HTTP/1.1 202 Accepted
Location: /scrape/01m9e8r7farrdnbb0qey44t5wx

{"data":{"id":"01m9e8r7farrdnbb0qey44t5wx","status":"pending","links":{"self":"/scrape/01m9e8r7farrdnbb0qey44t5wx"}}}
```

```bash
curl http://localhost:8080/scrape/01m9e8r7farrdnbb0qey44t5wx
```
```json
{
  "data": {
    "id": "01m9e8r7farrdnbb0qey44t5wx",
    "status": "running",
    "progress": { "total_pages": 50, "processed_pages": 18, "percent": 36 },
    "stats": { "created": 360, "updated": 0, "unchanged": 0, "failed": 0 },
    "started_at": "2026-12-09T20:43:40Z",
    "finished_at": null,
    "error": null
  }
}
```

A coleta completa (50 páginas de listagem + 1000 páginas de detalhe) levou 107 s com um worker. A primeira terminou com `created: 1000`; a segunda, com `unchanged: 1000` e nenhum livro duplicado. Os status possíveis são `pending`, `running`, `completed` e `failed`. Um novo `POST /scrape` enquanto a coleta está ativa responde `409` com o id, o status e o link da coleta ativa:

```json
{"data":{"id":"01m9e8r7farrdnbb0qey44t5wx","status":"running","links":{"self":"/scrape/01m9e8r7farrdnbb0qey44t5wx"}},"message":"A scrape is already in progress."}
```

**Listar com filtros**

```bash
curl "http://localhost:8080/books?category=poetry&min_price=20&max_price=60&min_rating=3&per_page=2"
```
```json
{
  "data": [
    {
      "id": 1,
      "upc": "a897fe39b1053632",
      "title": "A Light in the Attic",
      "price": "51.77",
      "currency": "GBP",
      "stock": 22,
      "rating": 3,
      "category": { "id": 22, "name": "Poetry", "slug": "poetry" },
      "url": "https://books.toscrape.com/catalogue/a-light-in-the-attic_1000/index.html",
      "last_scraped_at": "2026-12-09T20:45:29Z"
    },
    { "...": "..." }
  ],
  "links": { "first": "...", "last": "...", "prev": null, "next": "..." },
  "meta": { "current_page": 1, "per_page": 2, "total": 10, "last_page": 5, "...": "..." }
}
```

**Detalhe, histórico e categorias**

```bash
curl http://localhost:8080/books/1
curl http://localhost:8080/books/1/price-history
curl http://localhost:8080/categories
```

**Erros**

```bash
curl "http://localhost:8080/books?min_rating=9"   # 422
```
```json
{"message":"The min rating field must be between 1 and 5.","errors":{"min_rating":["The min rating field must be between 1 and 5."]}}
```
```bash
curl http://localhost:8080/books/999999   # 404
```
```json
{"message":"Resource not found."}
```
Uma coleta ou rota inexistente responde o mesmo `404`.

## Como funciona

```
POST /scrape
  ├─ coleta pendente ou rodando? → 409 com o id dela
  └─ cria ScrapeRun (pending) → StartScrapeJob na fila → 202 + Location

StartScrapeJob
  ├─ status running, started_at
  ├─ baixa a home: sincroniza as 50 categorias e lê "Page 1 of 50" → total_pages
  └─ Bus::batch com um ScrapeCatalogPageJob por página (allowFailures)
        then → completed · catch → registra o erro · finally → finished_at (e failed se alguma página falhou)

ScrapeCatalogPageJob (uma página do catálogo)
  ├─ baixa a listagem e extrai as 20 URLs de detalhe
  ├─ baixa os 20 detalhes em paralelo (Http::pool)
  ├─ BookDetailParser → BookUpsertService para cada livro
  └─ processed_pages++
```

| Pasta | Conteúdo |
|---|---|
| `app/Scraping` | `BooksToScrapeClient` (HTTP), `CatalogPageParser`, `BookDetailParser`, `BookData` (DTO) |
| `app/Services` | `BookUpsertService`: cria ou atualiza o livro e grava o histórico |
| `app/Jobs` | `StartScrapeJob` e `ScrapeCatalogPageJob` |
| `app/Http` | Controllers finos, `ListBooksRequest` (validação) e API Resources |
| `app/Models` | `Book` (com o scope `filter`), `Category`, `BookPriceHistory`, `ScrapeRun` |

**Regras do upsert**, por livro e dentro de uma transação:

| Situação | O que acontece | Contador |
|---|---|---|
| UPC novo | Cria o livro e a 1ª entrada do histórico | `created` |
| Preço mudou | Atualiza o livro e grava o novo preço no histórico | `updated` |
| Outro campo mudou (estoque, título, avaliação, categoria) | Atualiza sem tocar no histórico | `updated` |
| Nada mudou | Atualiza só `last_scraped_at` | `unchanged` |

## Decisões técnicas

- **UPC como chave natural.** O UPC está na tabela da página de detalhe e identifica o produto. A URL também é única no banco, mas não serve de chave: ela carrega um slug que pode mudar. O índice único no UPC garante no banco, e não só no código, que rodar de novo não duplica.
- **Visita às 1000 páginas de detalhe.** Estoque (quantidade) e categoria só existem no detalhe; a listagem não basta.
- **Um job por página do catálogo, dentro de um `Bus::batch`.** Cada job cuida de 20 livros e tem retry próprio (3 tentativas). Uma página com problema não derruba as outras, e o progresso sai direto de `processed_pages / total_pages`. O batch dá os callbacks de fim de coleta sem precisar de um job "vigia".
- **Coleta educada.** São no máximo 10 requisições simultâneas (`Http::pool`), com `User-Agent` identificável, `retry(3, 500)` e timeouts de conexão (5 s) e de resposta (10 s).
- **Dinheiro nunca em `float`.** Usei `decimal(10,2)` no banco, cast `decimal:2` no model e `string` no PHP (`BookData::$price`). A comparação de preço usa `bccomp`, e a API devolve o preço como string (`"51.77"`), sem perda de precisão no JSON.
- **Categorias sincronizadas antes dos jobs paralelos.** O `StartScrapeJob` cria as 50 categorias da home uma vez, com `upsert` por `slug`. Assim os 50 jobs não disputam a criação da mesma categoria.
- **Contadores com `increment()`.** Vários jobs atualizam a mesma coleta ao mesmo tempo. O `UPDATE ... SET x = x + 1` é atômico no banco, enquanto ler, somar e salvar perderia atualizações.
- **Sem prefixo `/api` e erros sempre em JSON.** Usei `apiPrefix: ''` para as rotas ficarem como no enunciado. Como o skeleton só renderiza JSON para `api/*`, a aplicação força JSON em todo erro (`shouldRenderJsonWhen`). Todo 404 responde `Resource not found.`: a mensagem padrão do Laravel para um registro inexistente traz o nome da classe do model (`App\Models\Book`).
- **Respostas no formato exato da especificação.** O `POST /scrape` devolve só a referência da coleta (`ScrapeRunReferenceResource`: id, status e link), e o `GET /scrape/{id}` devolve o status completo (`ScrapeRunResource`). Os testes da API usam `assertExactJson`, que reprova campos a mais.
- **Validação em `FormRequest` e filtros num scope do model.** O controller fica com uma cadeia de query curta. O filtro de categoria usa o `slug`, o mesmo valor que `/categories` mostra.
- **ULID como id da coleta.** O id aparece na URL: o ULID não é sequencial (não dá para adivinhar outras coletas) e mesmo assim é ordenável por data.
- **Testes em MySQL, não em SQLite.** Índice único, `decimal`, transações e locks são exatamente o que o projeto precisa testar, e o SQLite se comporta diferente nesses pontos. O custo é rodar os testes dentro do Docker.
- **N+1 vira erro fora de produção.** Com `Model::preventLazyLoading`, uma relação carregada sob demanda dentro de uma lista lança exceção. A listagem carrega a categoria com `with('category')`.

### Índices

Conferidos com `EXPLAIN` no banco com os 1000 livros:

| Consulta | Índice usado |
|---|---|
| Filtro por categoria + faixa de preço | `categories.slug` (unique) e `books (category_id, price)` |
| Upsert (busca pelo livro) | `books.upc` (unique) |
| Histórico de um livro, ordenado por data | `book_price_histories (book_id, recorded_at)`, sem filesort |
| Só avaliação mínima | O otimizador prefere percorrer a chave primária, porque a listagem é ordenada por `id` com `limit`. Com 1000 linhas, é a escolha certa. |

## Trade-offs

- **Status "tudo ou nada".** Se uma página esgota as tentativas, a coleta termina `failed`, mesmo com os livros das outras 49 páginas salvos. Os contadores mostram o que foi salvo. Preferi não ter um status "parcial", que não está na especificação.
- **Falha de um livro não para a página.** Um livro com erro de rede, de parsing ou de banco vira `books_failed` e vai para o log com a URL. Já uma falha ao baixar a listagem faz o job inteiro ser re-tentado: como nenhum livro foi processado ainda, nada é contado em dobro.
- **Livro esgotado assume estoque 0.** O site atual não tem nenhum livro esgotado para conferir a marcação. Os detalhes estão em [Problemas encontrados](#problemas-encontrados-e-como-foram-tratados).
- **Histórico de preços sem paginação.** Só entra uma linha quando o preço muda, então a lista de cada livro é curta.
- **Listagem ordenada por `id`.** A paginação fica estável entre requisições. Ordenação customizável não estava no escopo.
- **Um worker por padrão.** A coleta leva cerca de 2 minutos. Dá para escalar com `docker compose up -d --scale worker=3`, já que os jobs são independentes, mas não medi o ganho.
- **Uma consulta de categoria por livro no upsert.** O `firstOrCreate` faz um `SELECT` por livro (1000 por coleta). Guardar os ids em memória economizaria isso, mas o ganho é pequeno perto das 1050 requisições HTTP.

## O que faria com mais tempo

- **Detectar coleta travada.** Se o worker morre no meio da coleta (container derrubado, por exemplo), ela fica `running` e o `POST /scrape` responde `409` até alguém corrigir o registro no banco. Um job agendado poderia marcar como `failed` uma coleta sem progresso há X minutos.
- **Ajustar os timeouts ao pior caso de rede.** Com o site travando em toda requisição, os retries HTTP de uma página podem passar dos 60 s do timeout padrão do worker, que então mata o job antes do retry terminar. Não testei esse cenário; o ajuste seria alinhar o `timeout` do job, o `retry_after` da fila e os retries HTTP.
- **Re-coletar só as páginas que falharam**, em vez de rodar tudo de novo.
- **Expor na API os livros que falharam** em cada coleta (hoje eles ficam só no log).
- **Índice só em `price`**, se o catálogo crescer e o filtro de preço sem categoria ficar lento.

## Problemas encontrados e como foram tratados

### Marcação desconhecida para livro fora de estoque

**Achado.** O estoque é lido do parágrafo `p.instock.availability` (`In stock (22 available)`). No catálogo atual, os 1000 livros estão em estoque: as 50 páginas de listagem trazem `class="instock availability"` em todos eles. Por isso não existe no site um exemplo real de como um livro esgotado é marcado. A própria classe `instock` sugere que um esgotado use outra (por exemplo, `outofstock`), mas isso não pode ser conferido.

**Risco.** Se o estoque fosse um campo obrigatório como os outros, um livro esgotado sem esse parágrafo lançaria `ParsingException` e não seria salvo.

**Tratamento.** O estoque é o único campo opcional do `BookDetailParser`. Sem o parágrafo, o estoque é gravado como `0` e o livro é salvo com todos os outros dados (UPC, título, preço, avaliação e categoria), que continuam obrigatórios. Não foi criado nenhum seletor para a marcação hipotética. O teste `assumes zero stock and keeps the book when the page has no in-stock paragraph` remove o parágrafo da página real e confere o resultado.

**Limitação aceita.** Se o site mudar a marcação de estoque de todos os livros, o estoque passa a ser gravado como `0` sem erro. A troca foi consciente: a prioridade é a coleta não parar, e o estoque é o único campo em que a ausência tem uma leitura plausível (indisponível). Uma mudança no resto da página continua falhando de forma explícita.

### URL de livro perto do limite de `varchar(255)`

**Achado.** Medindo as 50 páginas do catálogo, o maior título tem 205 caracteres e a maior URL absoluta tem 246. Com `varchar(255)` e o MySQL em modo strict, um título um pouco maior faria o insert falhar.

**Tratamento.** `books.url` é `varchar(500)`, e o índice único ainda cabe (2000 bytes em utf8mb4, abaixo do limite de 3072 do InnoDB). `books.title` ficou em `varchar(255)`.

### Risco de deadlock ao somar os contadores da coleta

**Achado.** Cada livro salvo grava uma linha no histórico de preços, que tem FK para `scrape_runs`. No InnoDB, essa checagem de FK trava a linha da coleta em modo compartilhado até o fim da transação. Se o contador (`books_created++`) fosse incrementado na mesma transação, cada job pediria o lock exclusivo dessa linha enquanto outro job ainda segura o compartilhado. Com jobs em paralelo, isso dá deadlock.

**Tratamento.** No `BookUpsertService`, a transação cobre só o livro e o histórico, que precisam ser atômicos. O `increment()` do contador roda depois do commit: é um `UPDATE ... SET x = x + 1` isolado, também atômico.

### Ligação entre o livro e a categoria sincronizada

**Achado.** A página de detalhe traz o nome da categoria no breadcrumb (`Poetry`), não o identificador. As categorias são sincronizadas a partir da barra lateral da home, então os dois lados precisam gerar a mesma chave.

**Tratamento.** A chave é `Str::slug(nome)`. Conferido contra o próprio site: nas 50 categorias, o slug gerado é idêntico ao que o site usa nos links (`catalogue/category/books/poetry_23/`). Se surgir uma categoria nova durante a coleta, o `firstOrCreate` a cria. No Laravel 13 ele é seguro contra corrida entre jobs: tenta o insert num savepoint e, se o índice único recusar, busca o registro existente.

### Coleta presa em `running` quando uma página falha

**Achado.** O fluxo planejado era `then` → `completed`, `catch` → registrar o erro e `finally` → `finished_at`, com `allowFailures()` para que uma página com problema não cancele as outras. Lendo o código do `Illuminate\Bus\Batch`: o `then` só roda quando `pendingJobs` chega a zero, e um job que falha de vez nunca decrementa esse contador. Ou seja, se uma página esgotar as tentativas, o `then` não roda. A coleta ficaria `running` para sempre, e o `POST /scrape` responderia 409 indefinidamente.

**Tratamento.** O status de falha é decidido no `finally`, que roda sempre ao fim do batch: se `$batch->hasFailures()`, a coleta vira `failed`, com a mensagem registrada pelo `catch`. O `then` continua marcando `completed` quando tudo dá certo. Se o próprio `StartScrapeJob` falhar (por exemplo, com o site fora do ar), o método `failed()` dele marca a coleta como `failed`. O teste `fails the scrape, instead of leaving it running, when a page fails for good` executa os callbacks do batch na ordem em que o Laravel os chama.

Falhas de um único livro (HTTP, parsing ou banco) não derrubam a página: viram `books_failed` e ficam registradas no log com a URL.

### Dois `POST /scrape` simultâneos

**Achado.** A regra "só uma coleta ativa" é uma checagem seguida de uma criação. Duas requisições quase simultâneas passariam pela checagem antes de qualquer uma criar a coleta, e duas coletas rodariam em paralelo sobre os mesmos livros.

**Tratamento.** A checagem e a criação rodam sob `Cache::lock` (no Redis, que é atômico). A segunda requisição espera o lock e então encontra a coleta recém-criada, respondendo 409.

### `max_price` sozinho reprovado pela regra `gte:min_price`

**Achado.** A especificação pede `max_price` com `gte:min_price`. Na regra do Laravel, quando o `min_price` não vem na query, o valor comparado é `null`, a checagem de tipo falha e a validação reprova. Ou seja, `GET /books?max_price=30` respondia 422 dizendo que `max_price` precisa ser maior ou igual a um campo que nem foi enviado. Confirmado lendo `validateGte` e executando a regra isolada.

**Tratamento.** No `ListBooksRequest`, o `gte` só é aplicado quando o `min_price` vem: `Rule::when($this->filled('min_price'), ['gte:min_price'])`. Quando os dois vêm, a comparação do Laravel usa `BigNumber` (brick/math), sem float. O dataset `by maximum price alone (inclusive)` cobre o caso.

### Tabela de batches já incluída no skeleton

**Achado.** O plano previa `php artisan make:queue-batches-table`, mas no Laravel 13 a migration `0001_01_01_000002_create_jobs_table` já cria a tabela `job_batches`. Rodar o comando geraria uma migration duplicada, e o `migrate` quebraria.

**Tratamento.** O comando não foi usado; a tabela vem da migration do skeleton.

### Imagem do Composer com PHP diferente do runtime

**Achado.** A imagem `composer:2` vem com PHP 8.5, mas o projeto roda em PHP 8.4. Resolver as dependências nela poderia gerar um `composer.lock` com pacotes que exigem 8.5.

**Tratamento.** A imagem do Composer só baixou o skeleton (`create-project --no-install`). Todas as dependências foram instaladas dentro da imagem do projeto, com PHP 8.4.

## Uso de IA

Usei o Claude Code (Claude Opus) como par de programação durante todo o projeto.

**Como foi o trabalho.** Antes da primeira linha de código, defini num documento de especificação a stack, o modelo de dados, os seletores do site, o fluxo em segundo plano, os contratos da API e um roteiro em sete etapas (setup, banco, parsers, upsert, coleta, API e acabamento). A IA trabalhou uma etapa por vez a partir dele. Ela escreveu a maior parte do código e dos testes, rodou a suíte a cada etapa e validou a coleta contra o site real, e cada entrega vinha com o motivo das decisões. Eu revisei o código de cada etapa, pedi as mudanças abaixo e fiz os commits.

**O que pedi para mudar em relação ao que a IA entregou:**
- A listagem de categorias veio com um campo `books_count` a mais, e as respostas do `/scrape` tinham campos além dos exemplos da especificação. Pedi para manter o formato exato do contrato, e os testes passaram a usar `assertExactJson`, que reprova campos extras.
- Com o debug desligado, o 404 ainda mostrava o nome da classe do model. Pedi uma mensagem genérica.
- O `.env.example` veio com `APP_DEBUG=true`. Depois de comparar prós e contras de expor o debug, mantive `false`; o diagnóstico fica nos logs dos containers.
- Quando a IA apontou que o site não tem nenhum livro esgotado para conferir a marcação, decidi que esse caso não podia interromper a coleta e pedi que ficasse registrado como achado (primeira seção de [Problemas encontrados](#problemas-encontrados-e-como-foram-tratados)).

**Onde a IA ajudou mais.** Os achados da seção de problemas (o deadlock na FK, o `then` do batch que não roda com falhas, a regra `gte` com campo ausente) surgiram de a IA ler o código do framework e reproduzir o comportamento antes de escrever a correção, sempre com um teste cobrindo o caso.

**Limites.** Os seletores do site vieram da especificação e foram conferidos nas fixtures HTML, que são páginas reais salvas do site. A IA não fez commits nem push: os commits são meus e não levam assinatura de IA.
