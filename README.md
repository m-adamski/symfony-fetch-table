# Fetch Table Bundle for Symfony

Fetch Table Bundle integrates the [Fetch Table JS](https://github.com/m-adamski/fetch-table) library with Symfony to
handle server-side pagination, searching, sorting, and filtering for HTML tables.

## Requirements

- PHP 8.4 or higher
- Symfony 8.0 or higher

## Installation

Install the bundle using Composer:

```bash
composer require m-adamski/symfony-fetch-table
```

If you use Symfony Flex, the bundle is enabled automatically. Otherwise, register it in `config/bundles.php`:

```php
return [
    // ...
    Adamski\Bundle\FetchTableBundle\FetchTableBundle::class => ['all' => true],
];
```

## Quick Start

### 1. Controller

Create a table instance using `FetchTableFactory`, configure columns and an adapter, and handle the incoming request:

```php
namespace App\Controller;

use Adamski\Bundle\FetchTableBundle\Adapter\Doctrine\RepositoryAdapter;
use Adamski\Bundle\FetchTableBundle\Column\DateTimeColumn;
use Adamski\Bundle\FetchTableBundle\Column\PropertyColumn;
use Adamski\Bundle\FetchTableBundle\Column\TextColumn;
use Adamski\Bundle\FetchTableBundle\Column\Twig\TwigColumn;
use Adamski\Bundle\FetchTableBundle\FetchTableFactory;
use App\Entity\Book;
use App\Repository\BookRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class BookController extends AbstractController {
    public function __construct(
        private readonly FetchTableFactory $fetchTableFactory,
    ) {}

    #[Route('/books', name: 'app_books', methods: ['GET'])]
    public function index(Request $request): Response {
        $table = $this->fetchTableFactory
            ->create('#books-table', [
                'ajaxURL'    => $this->generateUrl('app_books'),
                'ajaxMethod' => 'GET',
                'components' => [
                    'search'     => ['active' => true],
                    'pagination' => ['active' => true, 'pageSize' => 25],
                    'filter'     => [
                        'active'  => true,
                        'filters' => [
                            [
                                'columnName' => 'status',
                                'label'      => 'Status',
                                'type'       => 'select',
                                'values'     => ['available', 'borrowed'],
                            ],
                        ],
                    ],
                ],
            ])
            ->addColumn('title', TextColumn::class, [
                'label'      => 'Title',
                'searchable' => true,
                'sortable'   => true,
            ])
            ->addColumn('author', PropertyColumn::class, [
                'label'    => 'Author',
                'property' => 'author.name',
                'sortable' => true,
            ])
            ->addColumn('status', TextColumn::class, [
                'label'      => 'Status',
                'filterable' => true,
                'sortable'   => true,
            ])
            ->addColumn('createdAt', DateTimeColumn::class, [
                'label'    => 'Created At',
                'format'   => 'Y-m-d H:i',
                'sortable' => true,
            ])
            ->addColumn('actions', TwigColumn::class, [
                'label'    => 'Actions',
                'mapped'   => false,
                'expanded' => true,
                'template' => 'book/_actions.html.twig',
            ])
            ->createAdapter(RepositoryAdapter::class, [
                'entity'       => Book::class,
                'queryBuilder' => function (BookRepository $repository) {
                    return $repository->createQueryBuilder('book');
                },
            ]);

        if (null !== ($response = $table->handleRequest($request))) {
            return $response;
        }

        return $this->render('book/index.html.twig', [
            'table' => $table,
        ]);
    }
}
```

### 2. Twig Template

Render the table container and initialize Fetch Table JS using the `fetch_table_config` Twig function:

```twig
{% extends 'base.html.twig' %}

{% block body %}
<div id="books-table"></div>
{% endblock %}

{% block javascripts %}
{{ parent () }}
<script>
const tableConfig = {{ fetch_table_config (table)|raw }};
const fetchTable = new FetchTable (tableConfig.selector, tableConfig.config);

// Load the initial data
fetchTable.refreshData ();
</script>
{% endblock %}
```

## Columns

All column types inherit the following base options:

- `label` (string, required): Header text for the column.
- `type` (string, default: "text"): Column type sent to the front-end library.
- `className` (string, optional): CSS classes of the column header (`th`). They replace classes from
  `elements.table.tableHead.tableCell`.
- `cellClassName` (string, optional): CSS classes of the column cells (`td`). They replace classes from
  `elements.table.tableBody.tableCell`. Requires Fetch Table JS 0.6.0 or higher.
- `sortable` (bool, default: false): Enables column sorting.
- `searchable` (bool, default: false): Includes the column in text search queries.
- `filterable` (bool, default: false): Enables filtering for this column.
- `mapped` (bool, default: true): Indicates whether the column is mapped to source data.

### TextColumn

Renders text values directly from the item.

```php
->addColumn('title', TextColumn::class, [
    'label'      => 'Title',
    'searchable' => true,
    'sortable'   => true,
    'filterable' => true,
])
```

### PropertyColumn

Retrieves nested entity or array properties using Symfony PropertyAccess syntax (e.g., `author.name`).

- `property` (string, required): Property path to access.
- `defaultValue` (mixed, default: ""): Fallback value if the property is null or undefined.
- `expanded` (bool, default: true): Passes the entire object/array to the transformer.

```php
->addColumn('author', PropertyColumn::class, [
    'label'    => 'Author',
    'property' => 'author.name',
    'sortable' => true,
])
```

### DateTimeColumn

Formats `\DateTimeInterface` objects. `null` is displayed as an empty cell.

- `format` (string, default: "Y-m-d H:i:s"): Date format string accepted by `date()`.

```php
->addColumn('createdAt', DateTimeColumn::class, [
    'label'  => 'Created At',
    'format' => 'd.m.Y H:i',
])
```

### CallableColumn

Transforms column output using a custom PHP callback. `null` returned by the callback is displayed as an empty cell.

- `callable` (callable, required): Callback receiving the column value (or the full entity if `expanded` is true).
- `expanded` (bool, default: false): Whether to pass the entire entity/row to the callback.

```php
->addColumn('price', CallableColumn::class, [
    'label'    => 'Price',
    'callable' => function ($price) {
        return number_format($price / 100, 2) . ' USD';
    },
])
```

### TwigColumn

Renders a Twig template for each row (requires `symfony/twig-bundle`).

- `template` (string, required): Twig template path.
- `expanded` (bool, default: false): Passes the entire entity/row as `value` to the template.

```php
->addColumn('actions', TwigColumn::class, [
    'label'    => 'Actions',
    'mapped'   => false,
    'expanded' => true,
    'template' => 'book/_actions.html.twig',
])
```

Inside your Twig template:

```twig
<a href="{{ path('book_edit', {id: value.id}) }}">Edit</a>
```

## Adapters

Adapters connect FetchTable with your data storage.

### RepositoryAdapter

Uses Doctrine ORM QueryBuilder for database queries (requires `symfony/orm-pack`). Automatically applies sorting,
filtering, searching, and pagination to the QueryBuilder.

- `entity` (string, required): Entity class name.
- `queryBuilder` (callable, required): Callback accepting the entity repository and returning a
  `Doctrine\ORM\QueryBuilder` instance (or a `Result` instance).

```php
use Adamski\Bundle\FetchTableBundle\Adapter\Doctrine\RepositoryAdapter;

->createAdapter(RepositoryAdapter::class, [
    'entity'       => Book::class,
    'queryBuilder' => function (BookRepository $repository) {
        return $repository->createQueryBuilder('b')
            ->leftJoin('b.category', 'c')
            ->addSelect('c');
    },
])
```

### ArrayAdapter

Fetches and manipulates data from an in-memory PHP array.

- `data` (array, required): Array of records.

```php
use Adamski\Bundle\FetchTableBundle\Adapter\ArrayAdapter;

->createAdapter(ArrayAdapter::class, [
    'data' => [
        ['id' => 1, 'name' => 'Item 1', 'status' => 'active'],
        ['id' => 2, 'name' => 'Item 2', 'status' => 'inactive'],
    ],
])
```

### CallableAdapter

Gives full control over data fetching via a custom callback.

- `callable` (callable, required): Callback receiving
  `(Query $query, TransformerInterface $transformer, array $columns, array $config)`.

```php
use Adamski\Bundle\FetchTableBundle\Adapter\CallableAdapter;
use Adamski\Bundle\FetchTableBundle\Model\Query;
use Adamski\Bundle\FetchTableBundle\Model\Result;

->createAdapter(CallableAdapter::class, [
    'callable' => function (Query $query, $transformer, $columns, $config) {
        $data = [
            ['title' => 'Book A', 'status' => 'active'],
            ['title' => 'Book B', 'status' => 'inactive'],
        ];

        return (new Result())
            ->setData($transformer->transform($data, $columns))
            ->setTotalRecords(count($data));
    },
])
```

## Table Configuration

The second argument of `FetchTableFactory::create()` accepts table options:

```php
$table = $this->fetchTableFactory->create('#table-id', [
    'ajaxURL'     => '/api/books',
    'ajaxMethod'  => 'GET', // 'GET' or 'POST'
    'ajaxHeaders' => [
        'Content-Type'     => 'application/json',
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Custom-Header'  => 'value', // Custom headers are merged with the default ones
    ],
    'debug'       => false,
    'components'  => [
        'search'     => [
            'active' => true,
        ],
        'pagination' => [
            'active'         => true,
            'pageSize'       => 25,
            'availableSizes' => [10, 25, 50, 100],
            'style'          => 'standard', // 'standard' or 'simple'
            'description'    => [
                'active' => true,
            ],
        ],
        'filter'     => [
            'active'   => true,
            'allLabel' => 'All',
            'filters'  => [
                [
                    'columnName' => 'status',
                    'label'      => 'Status',
                    'type'       => 'select', // 'select' or 'button'
                    'values'     => ['active', 'inactive'],
                ],
            ],
        ],
    ],
]);
```

## Styling with Tailwind CSS

The library doesn't provide any styles, so CSS classes are set in the `elements` option. The following class contains
a complete example, which you can copy, adjust and share between tables:

```php
namespace App\Table;

final class TailwindElements {
    private const string BUTTON = 'inline-flex items-center rounded-sm px-3 py-2 font-semibold cursor-pointer disabled:cursor-default disabled:opacity-50';
    private const string DEFAULT_BUTTON = self::BUTTON . ' text-gray-900 hover:bg-gray-100';
    private const string ACTIVE_BUTTON = self::BUTTON . ' bg-indigo-600 text-white';
    private const string FIELD = 'rounded-md bg-white px-3 py-1.5 outline-1 -outline-offset-1 outline-gray-300';

    private const string HEADER_CELL = 'px-3 py-3 text-left font-semibold'

        // Only sortable columns have the "aria-sort" attribute
        . ' aria-[sort]:cursor-pointer aria-[sort]:hover:text-indigo-600 aria-[sort]:after:ml-1'
        . " aria-[sort=none]:after:content-['↕'] aria-[sort=none]:after:opacity-30"
        . " aria-[sort=ascending]:after:content-['↑']"
        . " aria-[sort=descending]:after:content-['↓']"

        // Header focused with the keyboard
        . ' focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-indigo-600';

    public const array ELEMENTS = [
        'container'  => [
            'header' => ['className' => 'flex flex-wrap items-center justify-between gap-4 py-3'],
            'footer' => ['className' => 'flex flex-wrap items-center justify-between gap-4 border-t border-gray-200 py-3'],
        ],
        'table'      => [
            'table'       => ['className' => 'min-w-full divide-y divide-gray-300 text-sm'],
            'tableHead'   => ['tableCell' => ['className' => self::HEADER_CELL]],
            'tableBody'   => [
                'tableBody' => ['className' => 'divide-y divide-gray-200'],
                'tableRow'  => ['className' => 'hover:bg-gray-50'],
                'tableCell' => ['className' => 'px-3 py-3 text-gray-600'],
            ],
            'placeholder' => ['className' => 'py-6 text-center text-gray-500', 'innerHTML' => 'No data available'],
        ],
        'search'     => [
            'input' => ['className' => self::FIELD, 'attributes' => ['placeholder' => 'Search..']],
        ],
        'filter'     => [
            'container' => ['className' => 'flex flex-wrap gap-6'],
            'item'      => [
                'container' => ['className' => 'flex items-center gap-2'],
                'label'     => ['className' => 'text-gray-700'],
                'select'    => ['select' => ['className' => self::FIELD]],
                'button'    => [
                    'button' => [
                        'default' => ['className' => self::DEFAULT_BUTTON],
                        'active'  => ['className' => self::ACTIVE_BUTTON],
                    ],
                ],
            ],
        ],
        'pagination' => [
            'button'       => [
                'default'  => ['className' => self::DEFAULT_BUTTON],
                'active'   => ['className' => self::ACTIVE_BUTTON, 'attributes' => ['aria-current' => 'page']],
                'previous' => ['innerHTML' => '&lsaquo;', 'attributes' => ['aria-label' => 'Previous page']],
                'next'     => ['innerHTML' => '&rsaquo;', 'attributes' => ['aria-label' => 'Next page']],
            ],
            'sizeSelector' => [
                'container' => ['className' => 'flex items-center gap-2', 'innerHTML' => '<span>Rows per page</span>'],
                'select'    => ['className' => self::FIELD],
            ],
        ],
    ];
}
```

```php
$table = $this->fetchTableFactory->create('#books-table', [
    'ajaxURL'  => $this->generateUrl('app_books'),
    'elements' => TailwindElements::ELEMENTS,
    // ...
]);
```

The direction of sorting is presented with variants of the `aria-sort` attribute:

| Variant                   | Applies to                            |
|---------------------------|---------------------------------------|
| `aria-[sort]:`            | Headers of all sortable columns       |
| `aria-[sort=none]:`       | Sortable columns not currently sorted |
| `aria-[sort=ascending]:`  | The column sorted in ascending order  |
| `aria-[sort=descending]:` | The column sorted in descending order |

Things to remember:

- **Tailwind CSS has to find the classes in PHP files.** If they are not scanned, add the directory in your CSS file with
  [`@source`](https://tailwindcss.com/docs/detecting-classes-in-source-files). The path is relative to the CSS file,
  e.g. `@source "../../src/Table";` in `assets/styles/app.css`.
- **Classes are replaced, not merged.** For example, `cellClassName` of a column replaces all classes from
  `tableBody.tableCell`, so repeat those you want to keep: `px-3 py-3 text-gray-600 text-right`.
- **Write complete class names.** Names built dynamically, e.g. `'text-' . $color`, are not detected.
- Sorting indicators require Fetch Table JS 0.5.0 or higher.

## License

This bundle is open source software licensed under the MIT License.
