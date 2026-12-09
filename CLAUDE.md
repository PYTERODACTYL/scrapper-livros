# CLAUDE.md

Especificação do projeto e regras de trabalho para assistentes de IA usados no desenvolvimento.
O desenvolvedor conduz as decisões, revisa todo o código e faz os commits; o assistente atua como par de programação.

---

## 1. Projeto

Scraper do site **Books to Scrape** (https://books.toscrape.com), uma livraria fictícia para prática de coleta de dados. Os livros coletados são persistidos em banco e expostos por uma API REST.

**Escopo**
- Coletar título, preço, estoque, avaliação, categoria e URL de todos os livros, percorrendo todas as páginas.
- Coleta disparada por `POST /scrape`, executada em segundo plano, com status em `GET /scrape/{id}`.
- Reexecuções não duplicam registros; mudança de preço atualiza o livro.
- API com listagem paginada, filtros (categoria, faixa de preço, avaliação mínima) e busca por ID.
- Histórico de preços (cada variação é registrada).
- Docker Compose subindo tudo com um único comando.
- Testes automatizados.

---

## 2. Regras de trabalho

- Código **idiomático de Laravel**, sem over-engineering: controllers finos, FormRequests, API Resources, Services, Jobs e Parsers. Sem DDD, repository pattern ou camadas extras.
- **Não inventar seletores nem estrutura do site.** Usar os da seção 5; qualquer seletor novo deve ser conferido contra as fixtures HTML.
- **Não adicionar funcionalidades fora do escopo** sem solicitação explícita.
- Toda decisão técnica relevante vem acompanhada de uma justificativa curta.
- Dinheiro **nunca** em `float`: `decimal(10,2)` no banco, cast `decimal:2` no model, comparações via string/`bccomp`.
- **Git é responsabilidade do desenvolvedor.** O assistente não executa `git add`, `git commit`, `git push`, nem cria branches ou PRs; apenas sugere a mensagem de commit.
- **Sem coautoria de IA.** Nenhum `Co-Authored-By`, `Generated with` ou assinatura de IA em commits, código ou comentários.
- Respostas seguem o formato da seção 9.

---

## 3. Stack

| Item | Escolha | Motivo |
|---|---|---|
| Linguagem/framework | PHP 8.4 + Laravel 13 | Ecossistema completo para API, filas, ORM e testes. |
| Banco | MySQL 8 | Dados relacionais (livro → categoria, livro → histórico); índice único garante ausência de duplicidade. |
| Fila | Redis (cliente `predis`) | Driver de fila padrão do Laravel; `predis` evita compilar extensão. |
| Background | Laravel Queues + `Bus::batch` | Progresso, callbacks e retries nativos. |
| HTTP | `Http` facade (`Http::pool`) | Concorrência controlada e testável com `Http::fake()`. |
| Parsing | `symfony/dom-crawler` + `symfony/css-selector` | Seletores CSS; resolução de links relativos via URI base. |
| Testes | Pest | Sintaxe enxuta, integrada ao Laravel. |
| Infra | Docker Compose: `app` (php-fpm), `nginx`, `worker`, `mysql`, `redis` | `docker compose up -d --build`. |

Rotas sem prefixo `/api` (`apiPrefix: ''` em `bootstrap/app.php`), conforme a especificação dos endpoints.

---

## 4. Modelo de dados

```
categories
  id, name, slug (unique), timestamps

books
  id
  upc             varchar UNIQUE   ← chave natural
  url             varchar UNIQUE
  title           varchar
  price           decimal(10,2)
  currency        char(3) default 'GBP'
  stock           unsigned int
  rating          unsigned tinyint (1–5)
  category_id     FK → categories
  last_scraped_at timestamp
  timestamps
  INDEX (category_id, price), INDEX (rating)

book_price_histories
  id, book_id FK (cascade), price decimal(10,2), scrape_run_id FK nullable, recorded_at
  INDEX (book_id, recorded_at)

scrape_runs
  id              ULID
  status          enum: pending | running | completed | failed
  batch_id        nullable
  total_pages, processed_pages
  books_created, books_updated, books_unchanged, books_failed
  error_message   nullable text
  started_at, finished_at, timestamps
```

**Regras de upsert** (`App\Services\BookUpsertService`, em `DB::transaction`):
- UPC inexistente → cria + 1ª entrada no histórico → `books_created++`.
- Preço mudou → atualiza + nova entrada no histórico → `books_updated++`.
- Outro campo mudou (estoque, título, avaliação, categoria) → atualiza sem histórico → `books_updated++`.
- Nada mudou → atualiza só `last_scraped_at` → `books_unchanged++`.
- Contadores de `scrape_runs` sempre via `increment()` (jobs em paralelo).

---

## 5. Estrutura do site

- Catálogo: `https://books.toscrape.com/catalogue/page-{N}.html` — 50 páginas × 20 livros = **1000 livros**.
- Total de páginas: `li.current` → `"Page 1 of 50"`. Próxima: `li.next a`.
- Item da listagem: `article.product_pod`; link do detalhe em `h3 a[href]` (relativo).
- Categorias (sidebar da home): `div.side_categories ul li ul li a` — **50 categorias**.
- Estoque (quantidade) e categoria existem apenas na página de detalhe.

**Página de detalhe**

| Campo | Seletor | Exemplo bruto |
|---|---|---|
| título | `div.product_main h1` | `A Light in the Attic` |
| preço | `div.product_main p.price_color` | `£51.77` |
| estoque | `div.product_main p.instock.availability` | `In stock (22 available)` |
| avaliação | `div.product_main p.star-rating` (classe) | `star-rating Three` |
| categoria | `ul.breadcrumb li:nth-child(3) a` | `Poetry` |
| UPC | `table.table-striped`, linha com `th` = `UPC` | `a897fe39b1053632` |

**Cuidados**
- Links relativos variam por página: criar o `Crawler` com a URL da página e usar `->link()->getUri()`.
- O símbolo de libra pode aparecer como `Â£`: extrair o preço por regex (`/\d+(?:\.\d{2})?/`) e forçar UTF-8.
- Avaliação `One..Five` → `1..5`; valor desconhecido lança exceção de parsing.
- `Out of stock` ou ausência de número → estoque `0`.
- Coleta educada: `User-Agent` identificável, concorrência limitada (~10), `retry(3, 500)` e timeout.

---

## 6. Fluxo em segundo plano

```
POST /scrape
  ├─ run pending/running existente → 409 com o id dele
  └─ cria ScrapeRun(pending) → dispatch StartScrapeJob → 202 + Location: /scrape/{id}

StartScrapeJob
  ├─ status = running, started_at
  ├─ sincroniza as 50 categorias a partir da home (evita corrida entre jobs)
  ├─ lê "Page 1 of N" → total_pages
  └─ Bus::batch([ScrapeCatalogPageJob(run, 1..N)])
        ->then(completed) ->catch(registra erro) ->finally(finished_at) ->allowFailures()

ScrapeCatalogPageJob(run, page)   (tries=3, backoff)
  ├─ baixa a listagem e extrai 20 URLs de detalhe
  ├─ Http::pool nos detalhes → BookDetailParser → BookUpsertService
  └─ processed_pages++
```

Classes: `App\Scraping\{BooksToScrapeClient, CatalogPageParser, BookDetailParser, BookData}`, `App\Services\BookUpsertService`, `App\Jobs\{StartScrapeJob, ScrapeCatalogPageJob}`, `App\Enums\ScrapeStatus`.

---

## 7. Endpoints

| Método | Rota | Descrição |
|---|---|---|
| POST | `/scrape` | Dispara a coleta (202 / 409) |
| GET | `/scrape/{id}` | Status da coleta |
| GET | `/books` | Lista paginada. Query: `category` (slug), `min_price`, `max_price`, `min_rating` (1–5), `per_page` (1–100, padrão 20), `page` |
| GET | `/books/{id}` | Detalhe do livro |
| GET | `/books/{id}/price-history` | Histórico de preços |
| GET | `/categories` | Lista de categorias |

Validação via FormRequest (`max_price` → `gte:min_price`; `category` → `exists:categories,slug`). Filtros com query scopes. Erros (404, 422) sempre em JSON.

---

## 8. Contratos de referência

### Parser — entrada → saída

```html
<ul class="breadcrumb">
  <li><a href="../../index.html">Home</a></li>
  <li><a href="../category/books_1/index.html">Books</a></li>
  <li><a href="../category/books/poetry_23/index.html">Poetry</a></li>
  <li class="active">A Light in the Attic</li>
</ul>
<div class="col-sm-6 product_main">
  <h1>A Light in the Attic</h1>
  <p class="price_color">£51.77</p>
  <p class="instock availability"><i class="icon-ok"></i> In stock (22 available)</p>
  <p class="star-rating Three"></p>
</div>
<table class="table table-striped">
  <tr><th>UPC</th><td>a897fe39b1053632</td></tr>
</table>
```

```php
new BookData(
    upc: 'a897fe39b1053632',
    title: 'A Light in the Attic',
    price: '51.77',
    stock: 22,
    rating: 3,
    category: 'Poetry',
    url: 'https://books.toscrape.com/catalogue/a-light-in-the-attic_1000/index.html',
);
```

Caso de borda: `Â£9.99`, `Out of stock`, `star-rating Five` → `price: '9.99'`, `stock: 0`, `rating: 5`.

### API

`POST /scrape` → 202
```json
{ "data": { "id": "01JFZ8K3M2Q7X9V4T6B1N5R8CD", "status": "pending",
            "links": { "self": "/scrape/01JFZ8K3M2Q7X9V4T6B1N5R8CD" } } }
```

`GET /scrape/{id}` → 200
```json
{
  "data": {
    "id": "01JFZ8K3M2Q7X9V4T6B1N5R8CD",
    "status": "running",
    "progress": { "total_pages": 50, "processed_pages": 18, "percent": 36 },
    "stats": { "created": 360, "updated": 0, "unchanged": 0, "failed": 0 },
    "started_at": "2026-12-10T14:00:02Z",
    "finished_at": null,
    "error": null
  }
}
```

`GET /books?category=poetry&min_price=20&max_price=60&min_rating=3&per_page=2` → 200
```json
{
  "data": [{
    "id": 1, "upc": "a897fe39b1053632", "title": "A Light in the Attic",
    "price": "51.77", "currency": "GBP", "stock": 22, "rating": 3,
    "category": { "id": 7, "name": "Poetry", "slug": "poetry" },
    "url": "https://books.toscrape.com/catalogue/a-light-in-the-attic_1000/index.html",
    "last_scraped_at": "2026-12-10T14:03:11Z"
  }],
  "links": { "first": "...", "last": "...", "prev": null, "next": "..." },
  "meta": { "current_page": 1, "per_page": 2, "total": 5, "last_page": 3 }
}
```

### Testes (Pest)

```php
it('parses a book detail page', function () {
    $html = file_get_contents(base_path('tests/Fixtures/book-detail.html'));
    $url  = 'https://books.toscrape.com/catalogue/a-light-in-the-attic_1000/index.html';

    $book = (new BookDetailParser)->parse($html, $url);

    expect($book->upc)->toBe('a897fe39b1053632')
        ->and($book->price)->toBe('51.77')
        ->and($book->stock)->toBe(22)
        ->and($book->rating)->toBe(3)
        ->and($book->category)->toBe('Poetry');
});
```

Cobertura mínima:
- Parsers de detalhe (fixture real + caso de borda) e de listagem (URLs absolutas, total de páginas).
- Upsert: idempotência e mudança de preço com histórico.
- `POST /scrape` (202, job despachado; 409 com run ativo) e `GET /scrape/{id}` (200, 404).
- `GET /books` com cada filtro, paginação e 422; `GET /books/{id}` (200, 404).
- Testes nunca acessam a internet (`Http::preventStrayRequests()`); fixtures em `tests/Fixtures/`.

### Commits

Conventional Commits em português brasileiro, sem trailers. O tipo (`feat`, `fix`, `chore`, `test`, `docs`) segue a palavra-chave do padrão; escopo e descrição em pt-BR, verbo no presente:
```
feat(scraping): adiciona parser da página de detalhe com testes baseados em fixtures
chore(docker): adiciona compose com app, worker, mysql e redis
test(api): cobre filtros e validação da listagem de livros
```

---

## 9. Formato de resposta

```
## Plano
- (até 5 itens)

## Arquivos
### caminho/do/arquivo.php
<conteúdo completo>

## Como verificar
docker compose exec app php artisan test --filter=...

## Decisões técnicas
- (decisão e justificativa)

## Commit sugerido
tipo(escopo): descrição
```

---

## 10. Etapas

0. Setup: Laravel 13, Pest, dependências, Dockerfile, `docker-compose.yml` com healthchecks, entrypoint com `migrate --force`, `.env.example`.
1. Banco: migrations, models, enum, factories, tabela de batches.
2. Parsers + fixtures + testes.
3. Upsert + histórico de preços + testes.
4. Coleta em segundo plano + endpoints de scrape + testes.
5. API de livros e categorias + testes.
6. README e revisão final.

## 11. Critérios de pronto

- [ ] `cp .env.example .env && docker compose up -d --build` sobe tudo sem passos manuais.
- [ ] Coleta completa termina em `completed` com 1000 livros e 50 categorias.
- [ ] Segunda coleta não duplica registros.
- [ ] Mudança de preço (em teste) atualiza o livro e gera histórico.
- [ ] Filtros, paginação e erros JSON funcionando.
- [ ] Suíte de testes verde.
- [ ] README com execução, decisões técnicas e uso de IA.
