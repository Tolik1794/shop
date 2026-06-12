# Product search service

`ProductSearchService` provides shared tokenized product search and relevance ranking for admin workflows.

Search matches active, non-deleted products by name, code, category, and parameter values. The caller selects a context:

- `ORDER` keeps all products allowed by the order product-search response builder.
- `PRODUCTION_OUTPUT` keeps manufacturable non-service products.
- `PRODUCTION_MATERIAL` keeps material products.

The service returns ranked products and pagination state. Controllers remain responsible for their response contracts: order search adds stock, production, price, and discount data, while recipe fields return compact Select2 results.
