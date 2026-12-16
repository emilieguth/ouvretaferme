<?php
namespace payment;

/**
 * Ce que le prestataire du TPE dit à payment des envois en cours et du pointage d'un marché. Aucune opération ne
 * rend un élément du prestataire : le pointage rend des règlements de payment, et le panneau de clôture un modèle
 * que seul l'écran du prestataire lit. Une méthode par opération de TerminalLib, que la classe déclarée par le
 * prestataire implémente toutes.
 *
 * Une carte passée au TPE par un poste de caisse se lit en tableau : `['id' => int, 'amount' => float, 'createdAt' =>
 * string]`, l'id de l'envoi, son montant et l'heure du serveur à laquelle il est parti, et chaque opération dit ce
 * qu'elle y ajoute. La réception d'une vente juge ses cartes (`settleCards()`), qu'elle désigne par
 * `['checkout' => int, 'amount' => float]`, et rend par carte une entrée que l'ouvert ne lit pas : il la passe entière
 * à `acceptCardUnrefunded()`, `lockCards()` et `attachCards()`.
 */
abstract class TerminalProviderLib {

	abstract public static function isSentBySale(\selling\Sale $eSale): bool;

	abstract public static function isSentBySales(\Collection $cSale): bool;

	abstract public static function isSentByElement(\selling\Sale|\selling\Invoice $eElement): bool;

	/**
	 * Le règlement attend-il au TPE, le montant parti y étant celui que la carte paiera.
	 */
	abstract public static function isSentByPayment(Payment $ePayment): bool;

	/**
	 * @return int[]
	 */
	abstract public static function getSalesSent(\Collection $cSale): array;

	/**
	 * Pose sur chaque pièce, toutes d'une même structure, ce que ses écrans lisent de l'envoi au TPE.
	 */
	abstract public static function applyToElements(\Collection $cElement): void;

	abstract public static function applyToSale(\selling\Sale $eSale): void;

	abstract public static function applyToPreparation(\selling\Sale $eSale): void;

	abstract public static function getPromotion(\structure\Structure $eStructure): ?array;

	/**
	 * Ce que l'écran des modes de règlement dit de l'offre du TPE, un modèle que seul
	 * `TerminalProviderUi::getMethodOffer()` lit.
	 */
	abstract public static function getMethodOffer(\structure\Structure $eStructure): array;

	/**
	 * Les TPE de la structure prêts à recevoir un montant, chacun `['id' => int, 'name' => string]`, que l'écran de la
	 * caisse sur appareil propose (`TerminalLib::getReaders()`).
	 *
	 * @return array<array{id: int, name: string}>
	 */
	abstract public static function getReaders(\structure\Structure $eStructure): array;

	/**
	 * Ce que la caisse sur appareil lit des gestes de sa carte, rendu par `TerminalLib::getCharge()` et porté par la
	 * marque du poste, présente sur chaque page de la caisse, où l'appareil relit une carte qui attend :
	 * - `route` : le début de l'adresse des trois gestes du poste, que l'appareil complète par `doCharge`,
	 *   `doCheckCharge` ou `doCancelCharge`. Chacun reçoit en POST `market` (la vente du marché) et `key` (la clé
	 *   du poste du preneur) ; `doCharge` reçoit aussi `reader` (un id de `getReaders()`), `amount` (en euros) et
	 *   `excluded` (les ids d'envois que le poste écarte) ; `doCheckCharge` et `doCancelCharge` reçoivent
	 *   `checkout`, l'id de l'envoi, ou rien pour le dernier envoi du poste. Une réponse lisible est un json
	 *   `{charge: {id, amount, createdAt, verdict, remaining}}`, le montant en centimes et `remaining` les secondes
	 *   d'attente qui restent, dont le verdict est `sent` (le TPE attend la carte), `successful` (la carte est
	 *   passée, sans vente encore), `attached` (la vente est déjà reçue), `uncertain` (le prestataire ne dit pas
	 *   encore ce qu'est devenue la carte), `failed` (rien n'est encaissé) ou `free` (une carte encaissée sans
	 *   vente, au même montant, proposée par `doCharge` au lieu d'envoyer) ; une réponse sans `charge` est un
	 *   refus, dont les noms viennent par la chaîne d'erreur ;
	 * - `unreached` : les noms des refus de `doCharge` qui disent que le TPE n'a pas reçu le montant, après
	 *   lesquels le vendeur renvoie ou choisit un autre moyen.
	 *
	 * @return array{route: string, unreached: string[]}
	 */
	abstract public static function getCharge(): array;

	/**
	 * Les ventes du marché que le compte du prestataire porte, rangées comme `\selling\SaleLib::getByParent()` les
	 * rend, que la caisse marque « trouvées ».
	 *
	 * @return int[]
	 */
	abstract public static function getSalesFound(\selling\Sale $eSaleMarket, \Collection $ccSale): array;

	/**
	 * La structure a-t-elle de quoi pointer ses marchés : un compte chez le prestataire, actif ou non.
	 */
	abstract public static function acceptPointing(\structure\Structure $eStructure): bool;

	/**
	 * « Vente payée » sur cette vente de caisse lance-t-elle un pointage de son marché.
	 */
	abstract public static function isPointableAfterPaid(\selling\Sale $eSale): bool;

	/**
	 * Le pointage en arrière-plan après « Vente payée ».
	 *
	 * @return \Collection les règlements mémorisés, chacun avec sa vente ; vide quand rien n'est mémorisé
	 */
	abstract public static function pointAfterPaid(\selling\Sale $eSaleMarket): \Collection;

	/**
	 * Le pointage du marché pour son panneau de clôture, un modèle que seul `TerminalProviderUi::getClosing()` lit ;
	 * NULL quand la structure n'a pas de compte à pointer.
	 *
	 * @param bool $isReachable FALSE sur hier : le prestataire n'est pas appelé, les ventes sortent non vérifiées
	 */
	abstract public static function pointForClosing(\selling\Sale $eSaleMarket, bool $isReachable): ?array;

	/**
	 * Ce que la clôture d'un marché alimente, une des constantes `TerminalLib::INTEGRATION_*`.
	 */
	abstract public static function getClosingIntegration(\structure\Structure $eStructure): string;

	abstract public static function synchronizeBySale(\selling\Sale $eSale): void;

	abstract public static function synchronizeByMarket(\selling\Sale $eSale): void;

	/**
	 * Relit l'envoi qui attend sur le poste s'il est échu, et le tranche.
	 */
	abstract public static function synchronizeByMarketDevice(\selling\MarketDevice $eMarketDevice): void;

	/**
	 * L'heure de l'envoi qui attend sur le poste, NULL s'il n'y en a pas, lue sous verrou avec `$forUpdate`.
	 */
	abstract public static function getSentAtByMarketDevice(\selling\MarketDevice $eMarketDevice, bool $forUpdate): ?string;

	/**
	 * Un envoi attend-il sur une vente de caisse du marché ou sur un de ses postes, lu sous verrou avec `$forUpdate`.
	 */
	abstract public static function isSentByMarket(\selling\Sale $eSaleMarket, bool $forUpdate): bool;

	/**
	 * Pose `charging` sur chaque poste du marché qui a un envoi en attente, en ne lisant que les envois des postes
	 * de `$eSaleMarket` : `['id' => int, 'createdAt' => string, 'remaining' => int, 'expired' => bool]`, les
	 * secondes qui restent au compte à rebours de l'appareil. `TerminalLib` a déjà posé NULL sur chacun.
	 */
	abstract public static function applyToMarket(\selling\Sale $eSaleMarket, \Collection $cMarketDevice): void;

	/**
	 * La carte `$checkout` du poste, NULL si elle n'en est pas une, avec `successful` (passée), `payment` (comptée par
	 * un règlement), `sale` (la vente qui la compte, vide sinon) et `identified` (le prestataire pourra dire ce
	 * qu'elle est devenue).
	 */
	abstract public static function getCard(\selling\MarketDevice $eMarketDevice, int $checkout): ?array;

	/**
	 * Les cartes passées par les postes `$cMarketDevice` du marché que rien ne compte encore, indexées par id, avec
	 * `marketDevice`, leur poste. Une carte que garde une vente mise de côté qui se reprendra n'y est pas.
	 */
	abstract public static function getCardsFree(\selling\Sale $eSaleMarket, \Collection $cMarketDevice): array;

	/**
	 * Les cartes libres du poste, qu'une vente mise de côté peut prendre pour sienne, indexées par id croissant.
	 * `$eMarketDevice` porte `structure` et `createdAt`.
	 */
	abstract public static function getCardsFreeByMarketDevice(\selling\MarketDevice $eMarketDevice): array;

	/**
	 * Le montant de chacune des cartes `$checkouts` du poste passée ou peut-être passée, sans règlement et que le
	 * gérant n'a pas vérifiée, indexé par id.
	 */
	abstract public static function getCardsUnsettled(\selling\MarketDevice $eMarketDevice, array $checkouts): array;

	/**
	 * Les cartes à vérifier du marché, indexées par id croissant, avec `uncertain` (peut-être passée), `setAside` (sa
	 * vente mise de côté ne se reprendra pas), `user` (le preneur du poste) et `verifiable` (le gérant connecté peut
	 * la marquer vérifiée).
	 */
	abstract public static function getCardsUnpaid(\selling\Sale $eSaleMarket): array;

	/**
	 * Pose sur chaque vente mise de côté `eSaleTaken`, la vente du même poste qui compte déjà sa carte, vide sinon.
	 */
	abstract public static function applySaleTaken(\Collection $cMarketDeviceSetAside): void;

	/**
	 * Juge, avant la transaction, les cartes `$cards` d'une vente du poste. Rend un verdict de
	 * `TerminalLib::CARD_VERDICTS` et, sauf sur `foreign`, l'entrée de chaque carte indexée par id.
	 */
	abstract public static function settleCards(\selling\MarketDevice $eMarketDevice, array $cards, bool $returning): array;

	/**
	 * Rejuge sous verrou, dans la transaction, les cartes que `settleCards()` a rendues. Rend le verdict et, sur
	 * `successful`, l'identifiant de la transaction de chaque carte indexé par id.
	 */
	abstract public static function lockCards(\selling\MarketDevice $eMarketDevice, array $cards): array;

	/**
	 * Rattache à la vente et à son règlement chacune des cartes `$cards` verrouillées par `lockCards()`.
	 *
	 * @param array<int, Payment> $payments le règlement de chaque carte, indexé par id
	 */
	abstract public static function attachCards(\selling\MarketDevice $eMarketDevice, \selling\Sale $eSale, array $payments, array $cards): void;

	/**
	 * La carte que `settleCards()` a jugée n'a été ni remboursée ni contestée depuis.
	 */
	abstract public static function acceptCardUnrefunded(array $card): bool;

	/**
	 * Ce que le prestataire dit de la carte `$checkout` qu'une vente mise de côté à `$setAsideAt` a scellée :
	 * `unpaid`, `paid` ou `unreadable`.
	 */
	abstract public static function readSealed(\selling\MarketDevice $eMarketDevice, int $checkout, string $setAsideAt): string;

	/**
	 * Rejuge sous verrou chaque paire de `$checkouts`, carte scellée en clé, carte de remplacement en valeur, créée
	 * strictement entre `$createdAfter` et `$createdBefore`. FALSE au premier écart.
	 */
	abstract public static function lockSubstitutes(\selling\MarketDevice $eMarketDevice, array $checkouts, string $createdAfter, string $createdBefore): bool;

	/**
	 * La carte du TPE se déclare-t-elle payée comme un autre moyen, et entre alors dans le remplacement du mode d'un
	 * règlement de caisse, dans un sens comme dans l'autre : aucun TPE de la structure ne la tient.
	 */
	abstract public static function isMethodReplaceable(\structure\Structure $eStructure): bool;

	/**
	 * Passe au mode de la carte du TPE, tous ou aucun, les règlements `$payments` (des ids) du marché que son pointage
	 * propose de basculer, et seulement eux. FALSE sans rien écrire si l'un ne peut pas basculer.
	 */
	abstract public static function switchMethod(\selling\Sale $eSaleMarket, array $payments): bool;

	/**
	 * Rapproche le règlement `$payment` (un id) du marché, que son pointage laisse « à vérifier » en face d'une
	 * transaction d'un autre montant, de cette transaction. FALSE sans rien écrire si le pointage ne le propose pas.
	 */
	abstract public static function attachGap(\selling\Sale $eSaleMarket, int $payment): bool;

	/**
	 * Le compte de la structure lit-il son historique : une carte déclarée payée s'y rattache alors à sa transaction.
	 */
	abstract public static function acceptTransactions(\structure\Structure $eStructure): bool;

	/**
	 * Les transactions du compte de la structure, du jour `$date` et du montant `$amount` au centime, qu'aucun règlement
	 * ne désigne encore, par heure croissante. NULL quand le compte ne répond pas. La lecture se fait hors de toute
	 * transaction SQL, et `$eStructure` est lue entière.
	 *
	 * @return array<int, array{paymentExternalId: string, date: string, amount: float}>|null
	 */
	abstract public static function getFreeTransactions(\structure\Structure $eStructure, float $amount, string $date): ?array;

	/**
	 * Verrouille le compte de la structure, dans la transaction de l'appelant, pour que deux enregistrements qui
	 * rattachent une transaction passent l'un après l'autre.
	 */
	abstract public static function lockAccount(\structure\Structure $eStructure): void;

	/**
	 * Le montant de la carte que le paiement au TPE écrit à la position `$position` des règlements qu'il rejoue : FALSE
	 * après avoir consigné le refus sur la ligne quand le TPE ne le prendrait pas.
	 */
	abstract public static function checkAmount(float $amount, int $position): bool;

	/**
	 * Pose sur le crédit d'une cagnotte par un encaissement ce que son panneau lit pour proposer l'envoi au TPE, dont
	 * les clés que `TerminalLib::applyToWallet()` a déjà posées à leur valeur sans prestataire. `$eElementCheckout` est
	 * l'envoi du geste qui vient d'avoir lieu, vide à l'ouverture du panneau.
	 */
	abstract public static function applyToWallet(Wallet $eWallet, \Element $eElementCheckout): void;

	/**
	 * Envoie au TPE posté (`reader`) le montant qui créditera la cagnotte du client à la réussite, sans rien écrire
	 * dans la cagnotte avant. Le TPE se lit dans la structure du client, et un refus se consigne en échec.
	 */
	abstract public static function createByCustomer(\selling\Customer $eCustomer, float $amount, ?string $description): \Element;

	/**
	 * Rend le panneau de crédit de la cagnotte après l'envoi.
	 */
	abstract public static function respondByCustomer(\stdClass $data, \Element $eElementCheckout): never;

	/**
	 * La sélection d'un règlement que le TPE a payé, que lisent `hasCheckout()`, `getRefunded()` et les écrans du
	 * prestataire.
	 */
	abstract public static function selectCheckout(): array;

	/**
	 * Le règlement, lu par `selectCheckout()`, a-t-il été payé au TPE.
	 */
	abstract public static function hasCheckout(Payment $ePayment): bool;

	/**
	 * Ce que le TPE a rendu du règlement lu par `selectCheckout()`, NULL quand il n'a rien rendu.
	 *
	 * @return array{refunded: float, refundedAt: string, fully: bool}|null
	 */
	abstract public static function getRefunded(Payment $ePayment): ?array;

}
?>
