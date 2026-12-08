# Coffeeciaga — Final Project Report

COMP3013 · Database Management Systems · Fall 2026 · Group 11

Report date: 8 December 2026. The cover is generated from the group roster in `build_report.py`. Release identity, SQL checksum and the source archive are inserted at build time. The four finalized ER views follow the report as Appendix A.

<!-- page -->
## Abstract and submission guide

Coffeeciaga is a database-backed management system for a small milk-tea chain. It connects customer ordering, drink recipes, employee qualifications, location-level ingredient inventory, replenishment requests and inter-location transfers. A successful order is fulfilled immediately: the server validates the entire basket, records the order and its makers, deducts ingredients and writes the stock ledger in one transaction. Replenishment is a separate dispatch-and-receipt workflow.

The delivered application contains 14 HTML pages and 17 MariaDB tables. Its historical dataset contains 583,552 rows, including 50,000 orders, 101,673 order lines and 397,801 inventory movements. On 8 December 2026 the submitted SQL was imported into a new, isolated MariaDB instance; all 16 business checks passed and the content fingerprints of all 17 tables matched the reference export. Performance evidence recorded on 3 December is preserved separately and is not presented as a new benchmark run.

The report distinguishes the implemented physical schema from its normalized logical decomposition. Most base relations satisfy BCNF under the stated functional dependencies. The deployed schema also retains repeated order prices, a generated active-request key, transfer-state information and ledger event copies. Their limitations and reconstruction-preserving decompositions are explained explicitly; the report does not claim that all 17 physical tables are unconditionally in 3NF or BCNF.

### The two submitted files

| File | Contents and use |
| --- | --- |
| COMP3013 26F Group11 Report.pdf | Formal report, finalized ER diagrams, public repository links and an embedded ZIP of the exact submitted source revision. |
| COMP3013 26F Group11 Database.sql | One complete schema-and-data export. Import into a new, empty database; no CREATE DATABASE or USE statement redirects the import. |

The PDF attachment is named `COMP3013_26F_Group11_Source.zip`. Open the PDF's Attachments panel in a desktop PDF reader to save it. If a browser viewer hides attachments, use the fixed-version source download linked on the cover. The archive includes the webpages, PHP backend, schema, simulator, tests, documentation and evidence; it excludes credentials, local runtime directories and Git internals.

### Reading map

Sections 1–3 explain the application and workflows. Sections 4–7 document the ER model, relations, dependencies and normalization. Sections 8–11 cover integrity, data generation, performance and verification. Sections 12–14 give reproduction instructions, requirement coverage and contribution attribution. Appendix A contains the four full-size ER views.

<!-- page -->
## 1. Problem, objectives and abstraction

### 1.1 Business problem

A chain must know what each store can sell, which ingredients an order consumes, who can make its drinks, and where replacement stock can come from. Counting a separate stock quantity for each drink is insufficient: two drinks may share milk, tea or pearls, so individually feasible lines can together exceed the available ingredients. Likewise, stock sent by a center is no longer available there, but is not yet available at the receiving store.

The central design problem is to make these facts agree across concurrent orders, inventory adjustments and transfers. Historical sales must retain the actual transaction price; historical consumption must survive later recipe edits. Large histories must remain searchable without loading an entire database into the browser.

### 1.2 Objectives

The system provides authenticated customer ordering and administrator maintenance, an auditable ingredient ledger, explicit replenishment and transport states, date-filtered management statistics, and reproducible historical data. The database is the shared source of business truth. PHP enforces transactional business operations; the browser is an interface to those operations. An independent command-line simulator generates events by invoking the same business functions.

### 1.3 Modeling assumptions

| Assumption | Consequence |
| --- | --- |
| Every successful order is made immediately; there is no production queue. | Maker assignment and ingredient deductions occur in the checkout transaction. Payment, refunds and preparation-time scheduling are outside scope. |
| Each employee belongs to one store and may be qualified for several categories. | Every order line names a qualified employee of the selling store. |
| A drink has one category and a recipe expressed in ingredient base units. | Cart-wide demand is the sum of recipe amount multiplied by cup quantity. |
| Each location has one inventory record per ingredient. | Store stock has a capacity; a transfer center has no configured capacity, but still has finite on-hand stock. |
| One active replenishment request is allowed per inventory record. | Existing active requests are reused; additional dispatched quantities cannot exceed their unassigned amount. |
| Transport arrival time is advisory. | An administrator can record receipt before the estimated arrival time; inventory and status must still update consistently. |

Default inventory levels are initialization choices, not permanent dependencies: on-hand stock starts at 40% of capacity, the reorder point at 25%, and the reserve level at 80%. Authorized maintenance can subsequently change them independently within valid bounds.

<!-- page -->
## 2. Architecture and implemented interfaces

### 2.1 Component boundaries

```text
Customer / Administrator browser
             | HTTP + session cookie
             v
Apache -> PHP API -> transactions and business rules
                           | PDO / prepared SQL
                           v
                    MariaDB / InnoDB
                           ^
                           | same PHP business functions
                  CLI discrete-event generator
                  (seed, config, heap, logs outside DB)
```

The frontend uses HTML, CSS and JavaScript; it does not connect directly to MariaDB. PHP provides registration, authentication, queries and writes. State is persisted in the database, so different browsers can observe the same business records after a refresh or new query. There is no automatic push notification or shared browser session between Edge and Chrome.

The historical simulator is an offline process, not a mandatory server for ordinary ordering. It supplies virtual event times while normal web actions use the application clock. Simulation configuration, random seeds, pending event queues and rejected-order logs remain outside the 17 business tables. An online simulation controller, grid animation and LP optimizer are optional extensions, not delivered features.

### 2.2 Complete page inventory (14 HTML files)

| HTML page | Implemented function |
| --- | --- |
| index | Landing page, language and role entry points. |
| signup / login | Customer registration with name, unique phone and password; customer login. |
| profile | Customer home with ordering and personal-order-history links. |
| stores / menu | Store selection; category menu, basket, total and checkout. |
| orders | The authenticated customer's full order history, filters and detail view. |
| admin-login / admin | Administrator authentication and management navigation. |
| admin-stores / admin-store-menu | Store selection and administrator menu view. |
| admin-maintenance | Customer and master-data maintenance; menus, recipes, employees, locations, ingredients and inventory. |
| admin-transfer | Replenishment requests, dispatch sources, quantities, batches, receipt and cancellation. |
| admin-stats | Date-range sales, ingredient movements, historical balances and transfer statistics. |

<!-- page -->
## 3. End-to-end business workflows

### 3.1 Registration, authentication and ordering

A customer registers a name, phone and password, logs in using the phone, selects a store, and adds available drinks to a basket. The server obtains the customer's identity from the session rather than trusting a customer ID submitted by the browser. Menu prices and makers are resolved again on the server.

For each ingredient i, the required quantity is the sum over basket lines of `recipe_amount(i, drink) × cups`. PHP checks the combined demand against the selling location's current stock. If any ingredient is insufficient, the entire order is rejected and no partial order, deduction or movement is committed. If all requirements are met, PHP inserts the order and its lines, deducts stock, records a negative consumption movement per line and ingredient, and checks whether a replenishment request is needed. These changes commit together.

A maker must belong to the selling store and be qualified for the drink's category. Each line records its own maker, quantity and transaction unit price. A line ID identifies a specific row of an order; it does not identify a drink category. The model allows repeated drink IDs in one order, for example where makers differ.

### 3.2 Master-data maintenance and stock adjustment

Administrators maintain locations, stores, categories, ingredients, drinks, recipes, employee qualifications and per-store menus. Current menu prices and recipes affect later orders; they do not overwrite historical order prices or consumption movements. Referenced records are protected by foreign keys, so deleting a master record with history is not a universal operation. Disabling a menu item is available when saleability should change while history is retained.

Inventory adjustment changes the balance and writes the corresponding ledger difference in one transaction. Center maintenance supplies a bulk ingredient-stock interface. Its optimistic expected-value check rejects a batch if another operation has changed any edited stock or threshold in the meantime, avoiding a silent overwrite of a dispatch. Centers use NULL capacity, not a fabricated huge maximum.

### 3.3 Replenishment, dispatch and receipt

A stock balance strictly below its reorder point can create a request toward its reserve level, taking outstanding deliveries into account. An administrator selects a source with available stock and confirms a quantity. Dispatch immediately deducts the source stock and records an in-transit transfer. Receipt credits the destination stock and creates the matching positive movement once. The next page describes the states and allocation limits.

### 3.4 History and management analysis

Customers can inspect their own orders. Administrators can filter complete order, request, transfer and movement histories by supported dates, states, identifiers and keywords, with server-side pagination. Statistics aggregate actual order prices, cups and movements within an explicitly selected interval. The default is the most recent year; a custom interval exposes virtual-time historical data.

<!-- page -->
## 3.5 Transfer states and inventory conservation

| Term / state | Meaning in this implementation |
| --- | --- |
| OPEN | Active replenishment request created but not yet dispatched by the normal workflow. |
| PARTIAL | Some or all of the requested quantity has been dispatched, but the request is not fully received. Received quantity may still be zero; even a fully allocated request stays PARTIAL while its delivery is in transit. |
| FULFILLED | Received quantities meet the request quantity. The request is closed. |
| CANCELLED | Unfulfilled remainder is cancelled. Cancellation is rejected while a related batch is still in transit. Existing received history remains. |
| IN_TRANSIT | Source stock has been deducted; the destination has not yet been credited. |
| RECEIVED | Receipt has been recorded and destination stock credited. Duplicate receipt is rejected. |

### Allocation quantities

```text
Unassigned request quantity
  = requested quantity - received quantity - in-transit quantity

Available source stock
  = max(0, source on_hand - source reserve_level)
```

A dispatch must be positive and fit both limits. Store capacity and other outstanding destination deliveries also constrain safe allocation. Thus, a request with 2,900 g unassigned cannot accept a 5,000 g dispatch merely because the center has ample stock. The limit is the request's remaining allocation, not the source's capacity.

The source and destination must differ. Every transfer line fulfills one request; the requested ingredient and destination inventory determine what is delivered. A batch can have several lines, and a request may be fulfilled through multiple batches. A batch/request pair is therefore not assumed to be a line key.

### Timing and conservation

Dispatch removes stock at the source and writes a negative DISPATCH movement. Receipt later adds exactly that quantity at the destination and writes a positive RECEIPT movement. Between these events, the quantity is in transit. A premature receipt relative to the estimate is accepted by design; a receipt timestamp before dispatch is not a valid completed business event.

The status is not itself a transport engine. PHP performs the inventory effects atomically when the operation is accepted. The simulator decides when to invoke receipt. This separation keeps the database usable for direct human administration without imposing simulated travel time on every manual action.

<!-- page -->
## 4. Conceptual ER model: entities

The finalized Chen model is included as four vector pages in Appendix A. Rectangles denote entities, diamonds denote relationships and ovals denote attributes. Repeated entities across views are the same entity, not additional tables. The model contains 14 distinct entity types and 21 named relationships. Three M:N relationships become explicit associative tables in the 17-table physical design.

| Entity | Identity and business meaning |
| --- | --- |
| Customer | customer_id; purchaser identified for login by a unique phone. |
| SalesOrder | order_id; one purchase at a store and time by one customer. |
| OrderItem | order_item_id; a drink, quantity, maker and unit price within an order. |
| Drink | drink_id; a named product classified in one category. |
| Category | category_id; drink classification and employee qualification domain. |
| Employee | employee_id; store employee with a unique login and role. |
| Store | store_id; the selling subtype associated with one location. |
| Location | location_id; physical store or transfer center, address and grid coordinates. |
| Ingredient | ingredient_id; stock material with a unique name and base unit. |
| Inventory | inventory_id; stock and thresholds for one location/ingredient pair. |
| ReplenishmentRequest | request_id; a quantity requested for one inventory record. |
| Transfer | transfer_id; source, destination and dispatch/receipt information for a batch. |
| TransferItem | transfer_item_id; quantity assigned from a transfer to one request. |
| InventoryMovement | movement_id; signed change of one ingredient balance and its business cause. |

The associative tables are EmployeeCategory for qualifications, Recipe for ingredient quantities and StoreMenu for local saleability and price. They implement the AssignedTo, Uses and Offers relationships respectively.

A CENTER location has no Store row. It therefore appears in location and inventory management and may supply stock, but does not appear as a customer ordering store. A STORE location has a Store row and can own employees, menus and orders. The revised center capacity encoding changes no entity or relationship in the finalized model.

<!-- page -->
## 4.1 Sales, recipe and location relationships

The following cardinalities describe intended legal business states. Some minimum-participation and cross-table rules require application transactions in addition to foreign keys.

| No. / Relationship | Cardinality and interpretation |
| --- | --- |
| 1. Places | A customer can place zero or many orders; each order has exactly one customer. |
| 2. Contains (order) | A completed order contains one or more order lines; each line belongs to exactly one order. |
| 3. For | Each order line refers to one drink; a drink can occur in zero or many historical lines. |
| 4. Receives | A store receives zero or many orders; each order is sold by one store. |
| 5. Makes | An employee makes zero or many order lines; every accepted line records one maker. Store membership and category qualification must match. |
| 6. Classifies | One category classifies zero or many drinks; each drink belongs to exactly one category. |
| 7. Employs | A store employs zero or many employees; each employee belongs to one store. |
| 8. AssignedTo | Employees and categories have an M:N qualification relationship. The pair is unique in EmployeeCategory. |
| 9. LocatedAt | Every store corresponds to exactly one location; a location has zero or one Store row. Centers have none. |
| 10. Holds | A location holds zero or many inventory records; every inventory record belongs to one location. |
| 11. Tracks | Each inventory record tracks one ingredient; an ingredient may be tracked at many locations. The location/ingredient pair is unique. |
| 12. Uses | A usable drink recipe contains one or more ingredients; an ingredient can appear in many recipes. Recipe.amount belongs to this M:N relationship. |
| 13. Offers | Stores and drinks have an M:N offering relationship. Current price and availability belong to StoreMenu, not to Drink alone. |

All stores share product identities and recipes while independently maintaining menu prices, availability and inventory. A customer can visit many stores through separate orders; no additional Customer–Store bridge is necessary because SalesOrder records the actual visits and their times.

<!-- page -->
## 4.2 Replenishment and ledger relationships

| No. / Relationship | Cardinality and interpretation |
| --- | --- |
| 14. RequestsFor | An inventory record can have many historical requests; each request concerns exactly one inventory record. At most one is active at a time. |
| 15. Fulfills | A request can have zero or many transfer lines; each line contributes to one request. Multiple lines or batches may jointly fulfill it. |
| 16. Contains (transfer) | A dispatched batch has one or more transfer lines; each line belongs to exactly one transfer. |
| 17. From | A transfer has exactly one source location; a location may originate many transfers. |
| 18. To | A transfer has exactly one destination location; a location may receive many transfers. Source and destination differ. |
| 19. Records | Every movement changes exactly one inventory record; an inventory record has zero or many movements. Its balance equals the sum of its signed movements. |
| 20. Consumption | An accepted order line causes one consumption movement for each used ingredient. A movement has at most one order-line source, present only for CONSUMPTION. |
| 21. TransferEvent | A transfer line causes one DISPATCH movement and, after receipt, one RECEIPT movement. A movement has at most one transfer-line source. |

OPENING and ADJUSTMENT movements have neither an order-line source nor a transfer-line source. The two optional cause links are constrained by movement type; an arbitrary movement cannot claim both causes. Conditional unique indexes prevent duplicate consumption effects for a line/inventory pair and duplicate dispatch or receipt effects for a transfer line.

### ER-to-relational mapping decisions

Each strong entity receives a surrogate primary key. A 1:N relationship is represented by a foreign key on its N side. LocatedAt is implemented by a unique Store.location_id foreign key. The three M:N relationships use composite-key associative relations. TransferItem remains an entity with its own identifier because a batch/request pair does not uniquely identify a physical line under the declared semantics.

Computed totals are queried instead of stored in SalesOrder. A customer's store visits are likewise derived through orders. The physical active_inventory_id column supports conditional uniqueness; it is a technical implementation of the active-request rule and not an extra business entity.

<!-- page -->
## 5. Complete relational schemas and keys

PK denotes a primary key; AK denotes another non-null candidate key; FK names its referenced relation. A question mark marks a nullable SQL attribute. All referenced IDs below target the named relation's primary key unless explicitly stated otherwise. These are the deployed schemas, including password hashes and technical columns.

### 5.1 Identity, locations and product definitions

```text
Customer(customer_id PK, name, phone AK, password_hash)

Location(location_id PK, name, location_type,
         grid_x, grid_y, address)

Store(store_id PK, location_id AK FK -> Location)

Category(category_id PK, name AK)

Drink(drink_id PK, category_id FK -> Category,
      name, description)

Employee(employee_id PK, store_id FK -> Store, name,
         login_name AK, password_hash, role)

EmployeeCategory(employee_id FK -> Employee,
                 category_id FK -> Category;
                 PK = (employee_id, category_id))

Ingredient(ingredient_id PK, name AK, unit)

Recipe(drink_id FK -> Drink, ingredient_id FK -> Ingredient,
       amount; PK = (drink_id, ingredient_id))
```

Customer names, drink names, location names, addresses and grid positions are not declared unique. Phone numbers, employee login names, category names and ingredient names are unique under the database's collation. Reusing a surname or a physical grid coordinate does not merge identities.

An ingredient's unit belongs to the ingredient definition; recipe amounts, inventory quantities and movements use that same unit. Amounts use fixed-point decimals, not binary floating-point accumulation. A qualification row says that the employee can make the category; it does not promise a preparation speed or represent a work queue.

<!-- page -->
## 5.2 Menus, transactions, transfers and movements

```text
StoreMenu(store_id FK -> Store, drink_id FK -> Drink,
          current_price, is_available;
          PK = (store_id, drink_id))

Inventory(inventory_id PK, location_id FK -> Location,
          ingredient_id FK -> Ingredient, on_hand, capacity?,
          reorder_point, reserve_level;
          AK = (location_id, ingredient_id))

SalesOrder(order_id PK, customer_id FK -> Customer,
           store_id FK -> Store, ordered_at)

OrderItem(order_item_id PK, order_id FK -> SalesOrder,
          drink_id FK -> Drink, maker_employee_id FK -> Employee,
          quantity, unit_price)

ReplenishmentRequest(request_id PK, inventory_id FK -> Inventory,
                     requested_quantity, created_at, status,
                     active_inventory_id? [generated])

Transfer(transfer_id PK, source_location_id FK -> Location,
         destination_location_id FK -> Location, dispatched_at,
         received_at?, status, expected_arrival_at?)

TransferItem(transfer_item_id PK, transfer_id FK -> Transfer,
             request_id FK -> ReplenishmentRequest, quantity)

InventoryMovement(movement_id PK, inventory_id FK -> Inventory,
                  order_item_id? FK -> OrderItem,
                  transfer_item_id? FK -> TransferItem,
                  quantity_delta, movement_type, occurred_at)
```

Money uses DECIMAL(10,2), stock amounts DECIMAL(12,3), and event timestamps DATETIME(3). Cup quantities are positive integers. On-hand stock is nonnegative; thresholds satisfy `0 <= reorder_point <= reserve_level`, with reserve and stock bounded by capacity when capacity is present. Store capacity is required by the business workflow; center capacity is NULL.

Additional nullable unique indexes are `(order_item_id, inventory_id)` and `(transfer_item_id, movement_type)` on movements and the generated active_inventory_id on requests. These are conditional uniqueness mechanisms, not additional candidate keys of the entire SQL table, because MariaDB allows multiple NULL entries in a unique index. [7]

<!-- page -->
## 6. Functional dependencies: assumptions and proof method

A functional dependency (FD) X → Y means that every legal pair of tuples agreeing on X also agrees on Y. It is a business constraint, not an accidental pattern in one dataset. Let F be the finite basis listed here and F+ its closure. `K -> rest` abbreviates K determining every attribute in its relation except K; its right side can be split into single attributes. The displayed basis is not claimed to be a minimal cover.

For a relation R, X is a superkey when its attribute closure X+ contains R, and is a candidate key if no proper subset remains a superkey. BCNF requires the determinant of every nontrivial FD in F+ to be a superkey. 3NF permits a non-superkey determinant only when the dependent attribute is prime, meaning it belongs to a candidate key. BCNF implies 3NF. For a binary decomposition, an intersection determining one component proves losslessness; dependency preservation is a separate property. [6]

### 6.1 Base FD basis

| Relation | Candidate keys and generating FDs |
| --- | --- |
| Customer | Keys: customer_id; phone. customer_id -> rest; phone -> customer_id. |
| Location | Key: location_id. location_id -> rest. |
| Store | Keys: store_id; location_id. store_id -> location_id; location_id -> store_id. |
| Category | Keys: category_id; name. category_id -> name; name -> category_id. |
| Drink | Key: drink_id. drink_id -> category_id, name, description. |
| Employee | Keys: employee_id; login_name. employee_id -> rest; login_name -> employee_id. |
| EmployeeCategory | Key: (employee_id, category_id). No nontrivial FDs under the stated M:N semantics. |
| Ingredient | Keys: ingredient_id; name. ingredient_id -> name, unit; name -> ingredient_id. |
| Recipe | Key: (drink_id, ingredient_id). This pair -> amount. |

For the listed key-only bases, any X that contains no candidate key cannot trigger an FD that adds an attribute. Thus it cannot determine anything nontrivial. Any determinant that can do so is a superkey. This addresses F+, not merely the visibly listed dependencies. The binary qualification relation is BCNF because it has no nontrivial FD; a general assertion that every all-key relation is BCNF would not be valid.

<!-- page -->
## 6.2 Remaining dependencies and key minimality

| Relation | Candidate keys and generating or conditional FDs |
| --- | --- |
| StoreMenu | Key: (store_id, drink_id). Pair -> current_price, is_available. |
| Inventory | Keys: inventory_id; (location_id, ingredient_id). inventory_id -> rest; pair -> inventory_id. |
| SalesOrder | Key: order_id. order_id -> customer_id, store_id, ordered_at. |
| OrderItem | Key: order_item_id. order_item_id -> rest; (order_id, drink_id) -> unit_price under the current uniform checkout price rule. |
| ReplenishmentRequest | Key: request_id. request_id -> rest. The generated expression also gives (inventory_id, status) -> active_inventory_id when treated as an attribute. |
| Transfer | Key: transfer_id. transfer_id -> rest. Receipt existence determines the stored status; optional facts require the NULL-aware treatment in Section 7. |
| TransferItem | Key: transfer_item_id. transfer_item_id -> transfer_id, request_id, quantity. |
| InventoryMovement | Whole-table key: movement_id, which -> rest. In the consumption subtype, (order_item_id, inventory_id) is also a key and order_item_id -> occurred_at. In the transfer subtype, (transfer_item_id, movement_type) is also a key. |

Within consumption rows, movement_type is constant. Within transfer-effect rows, an event type and transfer determine the event time; the transfer item and event type determine the source/destination inventory and signed quantity through related business facts. These subtype and cross-relation implications must not be misrepresented as unconditional keys over rows whose source IDs are NULL.

### Closure examples and excluded dependencies

Customer.phone+ obtains customer_id and then all Customer attributes; the empty set obtains none, so phone is minimal. For Inventory, `{location_id, ingredient_id}+` obtains inventory_id and all stock attributes, whereas either single ID cannot; the pair is minimal. The two IDs of Recipe together determine amount, while neither determines it alone.

Neither `(customer_id, store_id, ordered_at)` nor `(order_id, drink_id)` is assumed to identify an order or line. Repeated purchases and split makers are legal. The present algorithm's choice of the first qualified maker is not a permanent maker FD. Initial stock percentages are not FDs. Current recipe amount does not determine historical consumed quantity after a recipe change.

<!-- page -->
## 7. Normalization findings and logical decomposition

### 7.1 What is, and is not, claimed

Customer, Location, Store, Category, Drink, Employee, EmployeeCategory, Ingredient, Recipe, StoreMenu, Inventory, SalesOrder and TransferItem have BCNF logical forms under the stated key-only dependencies. Optional capacity is interpreted as an optional fact; it is not an extra determinant of stock. The logical targets below handle the remaining redundancies.

The deployed 17-table schema has not been migrated to those targets. In particular, a surrogate primary key does not remove other semantic dependencies, and a CHECK constraint or a generated column does not exempt an attribute from normalization analysis. Therefore the physical design has declared 3NF/BCNF exceptions. The logical decomposition is supplied for assessment rather than claimed as proof of full physical compliance. [4]

### 7.2 OrderItem: repeated price within an order

Let X = (order_id, drink_id). The current workflow enforces X → unit_price. X is not a superkey because the same drink may have multiple lines with different makers; unit_price is non-prime. This violates 3NF and hence BCNF.

```text
OrderPrice(order_id, drink_id, unit_price)
    PK = (order_id, drink_id)
OrderLine(order_item_id, order_id, drink_id,
          maker_employee_id, quantity)
    PK = order_item_id
```

The intersection X is the key of OrderPrice, so the decomposition is lossless by the binary intersection criterion. The projected dependencies preserve X → unit_price; order_item_id → X and X → unit_price together recover the original line-to-price FD. All remaining nontrivial determinants are keys, so both components are BCNF. This retains distinct makers and quantities rather than merging legitimate lines.

### 7.3 Requests: business facts and a generated index key

Remove active_inventory_id to obtain `RequestBase(request_id, inventory_id, requested_quantity, created_at, status)`. Its sole business key is request_id and it is BCNF under the declared base. The active subset produces `ActiveRequest(inventory_id, request_id)`, in which either attribute is a key. This can be a view instead of duplicated storage.

The original generated value is recovered by CASE: inventory_id for OPEN/PARTIAL, otherwise NULL. Thus removing and regenerating it loses no information. If it is included as an ordinary attribute, `(inventory_id, status) -> active_inventory_id` has a non-superkey determinant and non-prime dependent. Concurrency-safe active uniqueness is still necessary; decomposition does not implement that rule automatically. [8]

<!-- page -->
## 7.4 Transfer and ledger decomposition

### Transfer optional facts

```text
TransferCore(transfer_id, source_location_id,
             destination_location_id, dispatched_at)
TransferETA(transfer_id, expected_arrival_at)
TransferReceipt(transfer_id, received_at)
```

Each relation has transfer_id as its key and is BCNF. ETA and Receipt contain a row only when the corresponding fact exists. Join these optional relations to Core and derive status from receipt existence to reconstruct the physical representation. This is a reversible encoding using left outer joins; it is not a claim that an ordinary natural join over SQL NULL values satisfies the classical lossless-join theorem.

### Movement subtypes

```text
ManualMovement(movement_id, inventory_id, quantity_delta,
               movement_type, occurred_at)
    PK = movement_id
ConsumptionEffect(movement_id, order_item_id, inventory_id,
                  quantity_delta)
    PK = movement_id; AK = (order_item_id, inventory_id)
TransferEffect(movement_id, transfer_item_id, movement_type)
    PK = movement_id; AK = (transfer_item_id, movement_type)
```

Manual movements are OPENING or ADJUSTMENT and retain their independently specified time and signed quantity. Consumption effects obtain their timestamp through OrderItem → SalesOrder and add the constant CONSUMPTION label in a view. They retain actual historical quantity_delta: a later recipe cannot reproduce the old material usage safely.

Transfer effects obtain quantity from TransferItem with a negative sign for dispatch and a positive sign for receipt. The request identifies the ingredient and destination inventory; the source location and ingredient identify the source inventory. Dispatch and receipt timestamps come from Transfer. A reconstruction view adds these attributes and combines the disjoint subtypes using UNION ALL.

All nontrivial determinants in these subtype relations are keys under the stated dependencies, giving BCNF. Reconstruction additionally requires globally unique movement IDs across subtypes, exclusive subtype membership, valid foreign keys and the business equalities just described. It is a reconstruction under those constraints, not a pure FD-only projection proof. Cross-table equalities and aggregation rules still need transactional enforcement.

The normalization validation checks current price consistency, event times and ledger reconstruction prerequisites. Zero violations in the submitted snapshot support those premises for this dataset; they do not prove that arbitrary future SQL writes obey the business dependencies.

<!-- page -->
## 8. Integrity, concurrency and access control

### 8.1 Database and application responsibilities

Primary keys, foreign keys, unique indexes and CHECK constraints enforce identities, references, numeric bounds and valid row states. Foreign keys restrict removal of referenced history; the design does not cascade-delete business evidence by default. The active-request generated unique key and movement-effect unique indexes prevent duplicate active requests and duplicate event effects.

PHP enforces rules involving multiple rows or tables: recipe aggregation, maker qualification and store matching, transfer allocation, destination capacity, equality between stock and ledger, and whole-operation atomicity. Direct SQL access can bypass PHP rules. The database is consequently not described as independently validating every business fact without the application.

### 8.2 Transaction boundaries and locking

| Operation | Lock scope and atomic effects |
| --- | --- |
| Checkout | Lock the selling location; validate all lines and ingredients; record order, makers, deductions, movements and requests together. |
| Dispatch | Lock source and destination in stable location-ID order; validate allocation; deduct source; create transfer, lines and dispatch movements. |
| Receipt / cancellation | Lock destination; re-read state; credit once or enforce cancellation restrictions; update related requests. |
| Inventory adjustment | Protect the affected location and expected values; update stock and ledger together. |
| Shared master-data edits | Retain broader location protection where a recipe or shared definition can affect several stores. |

Unrelated stores no longer require one application-wide business lock. Stable ordering reduces lock inversion. A detected deadlock receives a bounded retry only after rollback; arbitrary errors are not blindly retried. Sessions are closed before longer business work where appropriate, avoiding unnecessary serialization on the session file.

### 8.3 Authentication and scope

Passwords are stored with PHP password hashing and checked with password_verify. SQL parameters use prepared statements; server-side sessions determine identity and role. Customers are limited to their own orders and customer operations; administrator endpoints verify the administrator role. Login regenerates the session ID. Read-only deployment mode rejects business writes, not merely their visible buttons.

This is a local course deployment. A shared local database service account is used; per-user MariaDB privileges, public-internet hardening and a security audit are not claimed. The project does not claim the optional database-authority, image-BLOB or advanced-trigger bonuses.

<!-- page -->
## 9. Dataset size and business consistency

The submitted export contains the following exact counts, confirmed by a fresh import on 8 December 2026. Master dictionaries are kept realistic rather than inflated to thousands of implausible categories or stores. The course's average-per-table requirement is met across all 17 tables. [3]

| Table | Rows | Table | Rows |
| --- | --- | --- | --- |
| customer | 10,003 | store_menu | 120 |
| location | 4 | inventory | 100 |
| store | 3 | sales_order | 50,000 |
| category | 7 | order_item | 101,673 |
| drink | 40 | replenishment_request | 8,270 |
| employee | 8 | transfer | 7,053 |
| employee_category | 25 | transfer_item | 8,270 |
| ingredient | 25 | inventory_movement | 397,801 |
| recipe | 150 | Total | 583,552 |

The mean is 34,326.59 rows per table, exceeding 10,000. OrderItem and InventoryMovement each strictly exceed 50,000 rows. SalesOrder has exactly 50,000 and is not counted as one of the two strictly-over-threshold tables.

### What the historical sample represents

There are 153,020 cups and CNY 1,955,875 in transaction revenue. The actual order dates run from 1 January to 18 March 2026. A statistics window spanning the whole year therefore contains dates outside the generated business interval. Zeroes there mean no stored business events; they do not demonstrate a year of simulated trading or a real store closure.

All 16 import checks passed: table count, ledger balance, inventory bounds, dispatch/receipt effects, consumption completeness and absence of extra consumption, nonempty orders, opening-time bounds, business hours, request allocation, foreign-key integrity, successful-order target, no remaining in-transit batches, no active requests, ETA receipt consistency and transport distance. All table content hashes also matched the release reference.

The sample is synthetic business data for testing and demonstration. The common synthetic customer password is 00000000 and is not an appropriate password policy for a production service. Existing non-generated accounts are not overwritten by customer initialization.

<!-- page -->
## 9.1 Reproducible data generation

The generator models transactions rather than independently filling tables with random foreign keys. It uses the same PHP checkout and transfer functions as the application, so failed demand is rejected and successful demand consumes real ingredient balances. Random names combine the documented given-name and surname lists; customer phone generation is deterministic, unique and idempotently extensible.

| Configuration | Submitted run |
| --- | --- |
| Random seed / start | 42 / 2026-01-01 00:00:00.000 |
| Daily business interval | 07:30 to 22:00 |
| Order arrivals | Independent per-store Poisson rate of 0.25 per minute. |
| Cups per attempted order | Normal draw, mean 3 and standard deviation 1.5; rounded and clipped to 1–10. |
| Replenishment source | Transfer center, location_id 4. |
| Dispatch inspection | Every 5 virtual minutes. |
| Travel | Manhattan grid distance at 1 grid unit per virtual minute. |
| Center external replenishment | At the low-stock rule, refill from the 99,999 threshold toward 999,999 and record an adjustment. |
| Stopping condition | 50,000 successful orders, then finish outstanding replenishment and transit events. |

An event heap advances directly to the next event time. It is not a fixed time-step loop. The seed, configuration and original baseline determine replay; stable event ordering and the same baseline are required in addition to a fixed random seed. Rejected attempts and generator diagnostics are external logs, not invented successful order rows.

The menu baseline supplies seven categories, 40 products and 25 ingredients. Idempotent initialization updates configured menus and stock, completes already dispatched transfers at one initialization timestamp, cancels undelivered request remainders, and records balancing adjustments. This is an initialization operation, not a normal historical-data maintenance command; it should not be run against the submitted historical copy during review.

### Export identity

The single SQL file was exported after transactions committed, with stable primary-key ordering and no source-database selection command. A SHA-256 checksum and per-table row-content fingerprints identify the supplied baseline. The exact file hash is shown on the release page at the end of the report. Content fingerprints include generated columns and row identifiers, so matching counts alone are not the validation criterion.

<!-- page -->
## 10. Large-data performance evidence

### 10.1 Experimental conditions

The preserved benchmark was run on 3 December 2026 using Windows, an Intel Core i7-11390H (4 cores / 8 threads), 15.79 GiB RAM, PHP 8.2.12 and MariaDB 10.4.32. InnoDB's benchmark buffer pool was 16 MiB, query cache was disabled, commit durability was 1 and isolation was REPEATABLE READ. Runs used isolated test copies and recorded SQL count, elapsed time and query plans. [2]

For the course's elementary operations, each of the 17 tables received 20 INSERT, primary-key SELECT and DELETE samples. Write timings included commit. All passed the stated limits. The maximum across all sampled tables was 80.22 ms for INSERT, 8.84 ms for SELECT and 63.78 ms for DELETE, below 1,000 / 2,000 / 2,000 ms respectively.

### 10.2 Representative query medians

| Query / workload | Before (ms) | After (ms) |
| --- | --- | --- |
| Daily statistics | 7,858.56 | 279.49 |
| Weekly statistics | 8,589.41 | 264.70 |
| Monthly statistics | 14,675.59 | 595.94 |
| Annual statistics | 23,391.58 | 1,365.99 |
| Empty statistics interval | 2,521.66 | 2.78 |
| Customer order history | 3.86 | 1.05 |
| Initial catalog | 85.09 | 11.35 |
| Transfer listing | 371.08 | 95.59 |

The annual statistics maximum in that query benchmark was 1,572.77 ms. A separate Apache HTTP check of the annual request recorded a 1,187.82 ms median and 1,376.88 ms maximum/p95 over 10 samples. Those are different measurements, not interchangeable SQL-only timings.

Business-operation tests over 20 samples recorded median/maximum times of 35.38/99.88 ms for checkout, 20.47/30.53 ms for dispatch and 16.23/24.05 ms for receipt. These results are local observations, not a universal service guarantee or a concurrent throughput benchmark. Repeated runs may have warm caches; no claim of a cold-cache workload is made.

<!-- page -->
## 10.3 Indexes, query changes and statistics

| Added index column sequence | Intended access path |
| --- | --- |
| sales_order(ordered_at, store_id) | Restrict order date range and store during aggregation. |
| order_item(order_id, drink_id, quantity, unit_price) | Cover sales aggregation after selecting orders. |
| inventory_movement(inventory_id, occurred_at, quantity_delta) | Query one inventory history and reconstruct balances. |
| inventory_movement(occurred_at, inventory_id, movement_type, quantity_delta) | Aggregate movements within a date interval. |
| replenishment_request(created_at) | Date-filtered request history. |
| transfer(dispatched_at) | Dispatch-date history. |
| transfer(status, received_at) | Completed receipt-date filtering and analysis. |

Measured index storage increased from 47.84 MiB to 81.48 MiB, a 33.64 MiB cost. These indexes trade storage and write maintenance for faster reads. Query-plan evidence is stored alongside the timing data; faster results are not attributed to indexes alone.

The statistics query aggregates movement facts before joining dimensions and calculates only the required period. Equivalence tests compare results against the prior computation. Catalog and transfer-list improvements also change the workload by using pagination and removing repeated per-row queries. Transfer-list query count fell from 604 to 7; the tested order listing fell from 8 to 3. These gains must not be described as a pure index experiment.

### Server-side histories and management charts

Large directories use pages, matching totals and bounded page sizes (default 50, maximum 100). History filters operate on all matching database rows rather than the browser's current page. Small lookup dictionaries remain loaded together. Stale asynchronous responses cannot overwrite newer filter selections.

Sales statistics use historical unit prices and show orders, cups, revenue, average order value, trends and top products. Category attribution follows the drink's current category, an explicit limitation when categories are later edited. Inventory charts distinguish opening balances, consumption, dispatch, receipt and adjustment; historical closing balances come from the ledger. Threshold lines describe current settings, not reconstructed historical threshold policies.

Transfer statistics use receipt dates and count a batch/ingredient duration once even when it contains several lines. Period aggregation weights averages by transfer counts. Missing receipts have no duration, rather than a fabricated zero-minute mean. Daily, Monday-based weekly and monthly groupings respect the selected interval, including partial first and last periods.

<!-- page -->
## 11. Verification and deployment evidence

### 11.1 Acceptance coverage

| Evidence / test | What was checked |
| --- | --- |
| Integration and concurrency tests | Whole-cart rollback, valid makers, historical prices and consumption, low-stock requests, and two processes competing for the last cup. |
| Locking tests | Independent stores can progress; concurrent receipt credits once; concurrent dispatch does not overallocate. |
| Center and initialization tests | NULL-capacity centers, ingredient coverage, expected-value conflict detection, idempotency, balancing and partial-request settlement. |
| Statistics / pagination checks | Millisecond date boundaries, complete filtered histories, aggregate equivalence, empty periods and frontend stale-response handling. |
| Apache workflow evidence | Real HTTP master creation/editing, stock adjustment, dispatch, early receipt, duplicate-receipt rejection, registration, login and read-only write rejection. |
| Normalization checks | Six snapshot checks for uniform order price and reconstruction premises; no violations in the validated dataset. |
| Fresh submission import | On 8 December, import into a separate server data directory on local port 18838; all 16 business checks and 17 fingerprints passed. |

The historical performance and Apache checks remain dated 3 December. The final import check confirms the delivered bytes and business data, rather than pretending to rerun all earlier benchmarks. Raw JSON results and reproduction commands are kept in `docs/evidence`, `docs/performance-report.md`, `docs/deployment-readiness.md` and `docs/apache-deployment.md`.

### 11.2 Apache dual-database deployment

The demonstrated XAMPP Apache configuration has a writable base site on 127.0.0.1:8080 and a historical read-only site on 127.0.0.1:8081. Each virtual host sets its own database identity and mode. This replaces the earlier use of two PHP built-in-server processes for the final local demonstration. Apache serves static assets and passes PHP requests to the configured PHP runtime.

DB_NAME selects the database and overrides local configuration; distinct host settings isolate base and demo data. Private source/configuration paths are blocked from HTTP. The historical site permits review while rejecting writes. An imported review copy can be writable for assessment without altering the archived SQL or the original demonstration database.

The local URLs are not an internet service and will not run on the marker's machine until installed. The public GitHub URL supplies source code, not a hosted database-backed demo. Installation and Apache validation commands are documented in the repository.

<!-- page -->
## 12. Reviewer reproduction instructions

Use the source ZIP embedded in this PDF or the fixed-version repository download. Install a compatible XAMPP environment (validated with PHP 8.2.12 and MariaDB 10.4.32), start MariaDB, and work from the extracted project root. Existing credentials or preinstalled databases on the author's computer are not required.

### 12.1 Import and validate the untouched baseline

The SQL is approximately 35.36 MB. A command-line import avoids phpMyAdmin upload limits. The following PowerShell example uses XAMPP at D:\xampp; adjust that path on another machine. The verifier requires a new database name containing `_sim`, creates it, checks the SQL checksum, imports the file and validates all tables. Supply your local database account through DB_USER and DB_PASS if it differs from the example.

```powershell
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3306'
$env:DB_USER = 'root'
$env:DB_NAME = 'milk_tea_sim_course_review'
New-Item -ItemType Directory -Path tmp -Force | Out-Null
Copy-Item docs/submission-manifest.json tmp/review-manifest.json
& 'D:\xampp\php\php.exe' sim/verify.php `
  --database=milk_tea_sim_course_review `
  --report=tmp/review-manifest.json `
  '--import=D:/submission/COMP3013 26F Group11 Database.sql'
```

Replace only the import-file path with the supplied SQL's actual location. An existing target is rejected, not cleared. Alternatively, create an empty utf8mb4 database in phpMyAdmin, select it, and import the single SQL. Do not run schema installation or menu initialization over the historical dataset. Compare the hash before importing and verify baseline fingerprints before making review changes.

### 12.2 Administrator access on a writable review copy

Choose a local password, set it as APP_REVIEW_PASSWORD in this terminal, then run `php backend/scripts/create_review_admin.php`. The helper requires DB_NAME to end in `_review`, adds the login `course_reviewer` at store 1, and refuses to overwrite an existing login. It prints no password. Remove APP_REVIEW_PASSWORD from the environment afterward.

This deliberately adds one employee after baseline validation. It does not modify the submitted SQL, existing administrators, orders or stock. Synthetic customer accounts use password 00000000; alternatively, register a new customer on the writable review copy. The exact archive baseline is preserved separately for reproducibility.

<!-- page -->
## 12.3 Launch, exercise and rebuild

### Quick local launch

For a first review, start the PHP development server from the source root with DB_NAME still pointing to the review copy. This is a convenience path; the final course demonstration used Apache as described in Section 11.

```powershell
$env:APP_READ_ONLY = '0'
& 'D:\xampp\php\php.exe' -S 127.0.0.1:8000 `
  -t . backend/router.php
```

Open `http://127.0.0.1:8000/frontend/index.html`. Use a separate browser or private window for customer and administrator sessions. Log into the administrator page using course_reviewer and the locally chosen password. Inspect a store menu, ingredient stock, transfer history and the statistics page. Set the statistics interval to 2026-01-01 through 2026-03-18 to view the actual generated order interval.

For final Apache installation, follow the checked-in deployment instructions and templates under `deploy/apache`; configure the extracted project directory and the intended database for each site. Keep the archived historical site read-only and use a separate writable copy for CRUD and checkout experiments. Restart Apache after changing its configuration and verify its configuration test before use.

### Suggested functional review

Register a customer, place a feasible order and verify its maker, transaction price and corresponding ingredient reductions. Try a basket whose combined ingredient demand exceeds stock and confirm that no partial order appears. In administration, inspect a low-stock request, dispatch within its remaining allocation, and verify source deduction. Receive the batch, check destination credit, then confirm that duplicate receipt is rejected. These changes belong only in the review copy.

### Rebuilding this report and locating evidence

The manuscript is `docs/report/final-report.md`. The PDF builder is `docs/report/build_report.py`; its `--help` documents the source archive and commit arguments. It uses ReportLab and pypdf, retains the ER pages as vectors, and embeds the archive without copying runtime secrets. The original ER source PDF is in `docs/report/assets/final-er.pdf`.

`docs/submission-manifest.json` contains generation configuration, exact export checksum and per-table content fingerprints without database passwords. `docs/submission.md` provides a concise handover checklist. Tests that rebuild `_test` databases must never be pointed at the submitted baseline or normal base database.

<!-- page -->
## 13. Requirement coverage and limitations

| Course requirement [1] | Delivered evidence / qualification |
| --- | --- |
| Report with problem, functions, assumptions, ER, relations, FDs, keys and contributions | Sections 1–14 and Appendix A. |
| At least 8 entities and 6 relationships | Finalized model: 14 distinct entity types and 21 relationships. |
| At least 10 pages, login/registration and at least 2 roles | 14 HTML files; customer and administrator authentication and authorization. |
| At least 4 complete workflows | Registration/ordering, master-data maintenance, stock adjustment, replenishment/dispatch/receipt and history/statistics. |
| Logical design in BCNF or 3NF | BCNF logical targets and decomposition proofs supplied. The retained 17-table physical schema has disclosed exceptions; full physical compliance is not claimed. |
| Average at least 10,000 records per table and at least 2 tables over 50,000 | 583,552 total; average 34,326.59; order_item and inventory_movement strictly exceed 50,000. |
| INSERT below 1 s; search/delete below 2 s | All sampled per-table elementary operations passed; timings and more complex query measurements in Section 10. |
| Display query execution time | Backend timing metadata is displayed by the management UI. |
| XAMPP / Apache operation | Dual-site local Apache deployment and HTTP evidence. |
| Final ER, webpages and one importable SQL | ER appended to this report; webpages and backend in PDF source attachment and fixed repository revision; one complete SQL supplied separately. |

The course specification sets the final deadline at 11 December 2026 and asks the group leader to submit one group copy through iSpace using the name COMP3013 26F Group11. The report has no specified page limit; the earlier one-to-two-page constraint applied to the initial ER statement. The two-file packaging here includes the source ZIP inside the PDF, with an external fixed-version fallback. The final iSpace slot configuration still governs uploading.

### Remaining boundaries

The system intentionally omits payment processing, refunds, queues, staff-speed modeling, supplier procurement, online interactive simulation, an LP scheduler and transport animation. Physical normalization migration would require a separately tested schema/API change. Statistics are synthetic and use current category attribution and current threshold settings where indicated. Local performance does not establish an internet deployment capacity or a response-time guarantee under arbitrary load.

<!-- page -->
## 14. Contribution attribution and references

### 14.1 Group responsibilities

Zhang Hanzhi was responsible for the complete technical project: requirements abstraction and ER design, relational design, frontend and PHP implementation, database initialization and simulation-based generation, integrity and performance verification, Apache deployment, integration and the live system demonstration. The following presentation roles are documented separately from technical implementation; they do not imply joint development of code or schema.

| Member | Student ID | Documented responsibility |
| --- | --- | --- |
| He Buwei / 何不为 | 2330005016 | Group presentation team. |
| Jiang Meishan / 姜美杉 | 2330005022 | Presentation of inventory, replenishment and transfer ER relationships. |
| Yi Zihao / 易子皓 | 2330005062 | Group presentation team. |
| Zhang Hanzhi / 张涵之 | 2330005063 | Full technical design, implementation, verification and deployment; live demonstration. |
| Zheng Zijie / 郑子杰 | 2330005068 | Presentation of sales, order, recipe and employee ER relationships. |

### 14.2 References and evidence

[1] COMP3013 Project Requirement 26F, five-page course project specification, supplied course document. Final submission requirements and grading criteria.

[2] Project repository, `docs/performance-report.md` and `docs/evidence/`: benchmark methodology, raw timings, query plans, workload and Apache evidence. Measurements dated 3 December 2026.

[3] Project repository, `docs/submission-manifest.json` and `docs/evidence/submission-import-20261208.json`: export identity, row fingerprints and fresh import validation.

[4] Project repository, `docs/BCNF-rec.md` and `tests/normalization.php`: detailed relational analysis and instance-level reconstruction checks. Logical decomposition is not a physical migration.

[5] Project repository, `docs/simulation.md`, `docs/apache-deployment.md` and `docs/deployment-readiness.md`: data generation, deployment and acceptance procedures.

[6] Rensselaer Polytechnic Institute, Database Systems course notes, [Normalization](https://www.cs.rpi.edu/~sibel/csci4380/fall2020/course_notes/normalization.html). Accessed 8 December 2026.

[7] MariaDB documentation, [NULL Values](https://mariadb.com/docs/server/reference/data-types/null-values). Accessed 8 December 2026.

[8] MariaDB documentation, [Generated Columns](https://mariadb.com/docs/server/reference/sql-statements/data-definition/create/generated-columns). Accessed 8 December 2026.

All project evidence paths refer to the fixed repository revision identified on the cover and release page. Appendix A follows with the finalized ER views: sales and fulfillment; location, inventory and recipe; replenishment and transfers; and inventory movements.
