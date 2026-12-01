<?php

declare(strict_types=1);

namespace App\Vector\Ai;

use Kinetis\VectorAi\Assistant\Assistant;
use Kinetis\VectorAi\Testing\ScriptedReplies;
use Kinetis\VectorAi\Writing\WritingAssistant;

/**
 * What the demo's `fake` AI provider answers (VECTOR_AI_<NAME>_TYPE=fake,
 * docs/ai.md), so plain-language filters and the assistant can be tried
 * (and the end-to-end suite can drive them) without a model: the filter
 * sentence below, typed on the orders list, gets the filter a model would
 * answer; the assistant question reads the low-stock products with
 * vector_query, then answers naming a product as `products#id`; with
 * `assistantWrites` on, the two restocking requests read products#9 with
 * vector_get and propose its stock (vector_update), which the admin
 * approves or rejects, and the assistant then acknowledges the decision;
 * the shipping request reads orders#184 the same way and proposes it
 * shipped; and writing help shortens the two texts below, an order's
 * notes and a product description's paragraph, and translates a delivery
 * note into French. Any other sentence gets no filter, and any other
 * message FALLBACK, which names the sentences above, so someone trying
 * the demo learns what to type. backend/.env.example configures the
 * fake provider; a real one configured instead never reads these.
 */
final class DemoAiReplies
{
    /** The sentence the end-to-end suite types on the orders list. */
    public const string PAID_OVER_500 = 'paid orders over 500';

    /** The question the end-to-end suite asks the assistant. */
    public const string LOW_STOCK = 'Which products are low on stock?';

    /** What the assistant answers it, once its query has run. */
    public const string LOW_STOCK_ANSWER = 'I listed the active products with 10 or fewer in stock, lowest first. Start with products#1, then check the rest of the list.';

    /** The product the restocking requests are about. */
    public const string RESTOCKED = '9';

    /** A request the assistant answers with a proposal: products#9's stock to 42. */
    public const string RESTOCK = 'Set the stock of products#9 to 42.';

    /** Another, proposing products#9's stock to 7. */
    public const string RESTOCK_AGAIN = 'Set the stock of products#9 to 7.';

    /** What the assistant answers once it proposed a restock. */
    public const string RESTOCK_ANSWER = 'I proposed the new stock of products#9; it changes once you approve it.';

    /** The seeded order the shipping request is about: paid, not shipped (demo:seed). */
    public const string SHIPPED = '184';

    /** A request the assistant answers with a proposal: orders#184's status to shipped. */
    public const string SHIP = 'Mark order ORD-000184 as shipped.';

    /** What the assistant answers once it proposed the shipment. */
    public const string SHIP_ANSWER = 'I proposed marking orders#184 as shipped; its status changes once you approve it.';

    /** What the assistant answers once the admin decided on a proposal. */
    public const string DECIDED_ANSWER = 'Noted: your decision on the change I proposed is recorded above.';

    /** The order notes the end-to-end suite asks writing help to shorten. */
    public const string LONG_NOTES = 'Please make sure to call the customer before the delivery, because the customer has asked us to call ahead before the parcel is delivered.';

    /** What writing help shortens them to. */
    public const string SHORT_NOTES = 'Call the customer before delivery.';

    /** The description paragraph the end-to-end suite selects and asks writing help to shorten. */
    public const string LONG_DESCRIPTION = 'This lamp gives a warm and pleasant light that is very suitable for reading in the evening and for other quiet activities at home.';

    /** What writing help shortens it to. */
    public const string SHORT_DESCRIPTION = 'A warm reading lamp for quiet evenings.';

    /** The delivery note the docs screenshots ask writing help to translate. */
    public const string DELIVERY_NOTE = 'Leave the parcel with the neighbour at number 12 if nobody is home.';

    /** Its French translation. */
    public const string DELIVERY_NOTE_FR = 'Laissez le colis chez le voisin du numéro 12 s\'il n\'y a personne.';

    /** What every message nothing is scripted for gets: the sentences the demo does answer, verbatim. */
    public const string FALLBACK = 'No reply is scripted for this message. Without a model, this demo answers: "'
        . self::PAID_OVER_500 . '" typed on the Orders list; "'
        . self::LOW_STOCK . '" asked of the assistant; and, with "Assistant may propose changes" on in the AI settings, "'
        . self::RESTOCK . '", "' . self::RESTOCK_AGAIN . '" and "' . self::SHIP . '". Writing help rewrites the order notes, '
        . 'product description and delivery note its README lists.';

    public static function replies(): ScriptedReplies
    {
        return ScriptedReplies::of([
            self::PAID_OVER_500 => json_encode([
                'conditions' => [
                    ['field' => 'status', 'op' => 'eq', 'value' => 'paid'],
                    ['field' => 'totalCents', 'op' => 'gt', 'value' => '50000'],
                ],
                'anyOf' => [],
                'q' => null,
                'explanation' => 'Paid orders with a total above 500.00.',
            ], JSON_THROW_ON_ERROR),
            self::LOW_STOCK => [
                ['toolCalls' => [['name' => 'vector_query', 'arguments' => [
                    'resource' => 'products',
                    'filter' => ['status' => 'active', 'stock' => ['lte' => '10']],
                    'sort' => 'stock',
                    'perPage' => 10,
                ]]]],
                ['text' => self::LOW_STOCK_ANSWER],
            ],
            self::RESTOCK => self::restock(42),
            self::RESTOCK_AGAIN => self::restock(7),
            self::SHIP => [
                ['toolCalls' => [['name' => 'vector_get', 'arguments' => ['resource' => 'orders', 'id' => self::SHIPPED]]]],
                ['toolCalls' => [['name' => 'vector_update', 'arguments' => ['resource' => 'orders', 'id' => self::SHIPPED, 'values' => ['status' => 'shipped']]]]],
                ['text' => self::SHIP_ANSWER],
            ],
            // the turn that tells the model how the admin decided ends with these words, whatever the decision
            Assistant::OUTCOME_PROMPT => self::DECIDED_ANSWER,
            // writing help keys by the delimited text, whatever the operation
            WritingAssistant::content(self::LONG_NOTES) => self::SHORT_NOTES,
            WritingAssistant::content(self::LONG_DESCRIPTION) => self::SHORT_DESCRIPTION,
            WritingAssistant::content(self::DELIVERY_NOTE) => self::DELIVERY_NOTE_FR,
        ], fallback: self::FALLBACK);
    }

    /**
     * Reads products#9, proposes its stock to $stock, then answers.
     *
     * @return list<array{text?: string, toolCalls?: list<array{name: string, arguments?: array<string, mixed>}>}>
     */
    private static function restock(int $stock): array
    {
        return [
            ['toolCalls' => [['name' => 'vector_get', 'arguments' => ['resource' => 'products', 'id' => self::RESTOCKED]]]],
            ['toolCalls' => [['name' => 'vector_update', 'arguments' => ['resource' => 'products', 'id' => self::RESTOCKED, 'values' => ['stock' => $stock]]]]],
            ['text' => self::RESTOCK_ANSWER],
        ];
    }
}
