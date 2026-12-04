# Production demand service

`ProductionDemandService` connects make-to-order sales positions with production orders.

## Confirmation flow

- An order entry explicitly selects `stock`, `production`, or `service` fulfillment.
- A draft production entry may remain incomplete. Confirmation requires an output warehouse, a manufacturable product, and an active default recipe.
- Confirmation validates production demand before opening the write transaction, so configuration errors leave the order in draft and return a user-safe quick-action response.
- Furniture Works demo recipes can be appended without purging business data:
  `php bin/console doctrine:fixtures:load --group=production_recipes --append --no-interaction`.
- Order confirmation creates one linked production order per production entry and immediately plans it.
- Stock reservations for production entries are accepted only from their linked completed production, so unrelated stock cannot silently fulfill the position.

## Completion and demand changes

- Completing linked production posts the normal `production` inventory document.
- Produced stock is reserved for the source order entry before the general awaiting-stock FIFO queue runs.
- The reservation is bound to the exact output batch created by the linked production inventory document. A sale shipment for the source entry consumes its reserved batches before the general FIFO sequence.
- General outgoing documents and shipments for other entries cannot consume quantities reserved on that production batch.
- Partial completion creates a new planned production order for the uncovered quantity.
- Reversing linked output releases its batch reservations in the posting transaction and synchronizes the sales order. Fully reversed work is canceled. The operator can plan outstanding demand again from the sales position. Posting a shipment requires live reservations on posted output of that position.
- Order cancellation or refusal cancels/replaces only draft or planned linked production. Reserved or started production is preserved and any excess output becomes general stock.

## Concurrency

Order confirmation, legacy demand planning, refusal, cancellation, and production completion run inside existing transactions and lock their parent business documents. The partial unique index on `production_order.source_order_entry_id` prevents duplicate active linked production orders.
