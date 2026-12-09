# Books Scraper

Coleta os livros do [Books to Scrape](https://books.toscrape.com), salva em MySQL e expõe os dados por uma API REST em Laravel 13.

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
