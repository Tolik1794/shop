# Payment review service

`OrderPaymentReviewService` derives read-only financial review state for orders.

For canceled orders, existing recorded payments are not edited, deleted or refunded automatically. If a canceled order still has a positive net paid amount, the service returns a review marker so the admin UI can warn accounting to process a manual outgoing payment or `Reverse` correction when money is actually returned.

New payments use the rate applicable to the payment date. A missing rate returns the submitted form with the currency pair and date. The manager resolves the rate before entering the write transaction, then applies it and checks the balance under the document lock.

The same service also derives order payment actions for the admin payments tab. Active orders with an unpaid remainder expose an incoming-payment action; canceled orders with a positive net paid amount expose an outgoing-refund action. Those actions are only UI hints for prefilled forms. The payment method/type remains editable; order refunds are identified by outgoing direction. `PaymentAmountLimitService` and `PaymentManager` enforce the backend caps so an order payment cannot exceed the remaining amount and a refund cannot exceed the net paid amount.

This service must not create `Payment` rows. Payment creation and reversal remain in `PaymentManager`, where document locks, history and payment-status recalculation are handled.

`OrderPaymentBalance` derives the current goods obligation from recorded order and line totals in each currency. Refused quantity reduces each affected line proportionally, including its recorded discount. Refuse preserves the original totals and records the balance change in order history. Payment status, incoming-payment defaults and validation use the reduced goods total. An active order with a refusal and a resulting surplus offers a refund up to that surplus. The canceled-order refund limit remains the net paid amount.

After a full posted customer return, the remaining amount due is zero. A positive net paid amount is available for an explicit outgoing refund in Payments. The original receipt stays in the ledger, and the outgoing payment reduces the available amount. The same rules apply when a delivered or completed order retains its status and posted return quantities cover all its non-canceled items.

For a partial posted customer return, the balance subtracts the returned share of each discounted line snapshot in both currencies. The order card shows the original goods total, adjusted goods total, recorded delivery and COD costs, and any refundable surplus separately. Order payment defaults and limits use the adjusted goods total. Posting or reversing a customer return recalculates payment status from the existing ledger inside the inventory transaction.

On the standalone admin payment form, document search suggestions supply the ordinary payment direction and remaining amount. An explicit direction takes precedence. Selecting the opposite direction leaves the refund amount to the operator, and existing eligibility and amount checks validate the submitted operation.

## Purchase balance

`PurchasePaymentBalance` subtracts the value of posted supplier returns and the net paid amount from the original base-currency total. It values partial returns using the returned share of the purchase line's saved total, including allocated delivery. Full line coverage offsets the purchase header total, including any rounding difference. Purchase totals and payment history remain available for audit.

The purchase details and payment defaults use the current balance. For purchases with a return credit, `PaymentAmountLimitService` caps outgoing payments at that balance. `PaymentManager` checks the cap again under the purchase lock using current persisted return quantities. Posting or canceling a return updates those quantities through the inventory progress recalculator.
