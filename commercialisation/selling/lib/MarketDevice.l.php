<?php
namespace selling;

class MarketDeviceLib extends MarketDeviceCrud {

	/** Ce qu'un appareil envoie avec sa clé, sur lui-même et sur sa vente : aucun n'a de sens sans elle. */
	const SEND_PROPERTIES = ['pending', 'marketSequence', 'marketChainHash', 'marketSeal', 'soldAt', 'customer', 'canceled', 'items', 'payments'];

	/** Ce que la session de l'appareil reçoit de son service, jamais le secret, que seul l'appareil garde. */
	const SESSION_PROPERTIES = ['id', 'status', 'sequence', 'chainHash', 'pending'];

	/** Ce qu'une grille de prix change à un article de l'écran de l'appareil (getScreenGrid()). */
	const SCREEN_GRID_PROPERTIES = ['unitPrice', 'unitPriceInitial', 'steps'];

	/**
	 * Les refus d'un envoi par la session qui gardent la vente sur l'appareil, pour la renvoyer telle quelle : une
	 * écriture concurrente, une session perdue, un autre compte ou un rôle de vente retiré, le plafond des mises de côté, qu'un renvoi
	 * plus tard peut franchir quand le gérant a repris ou écarté, et une carte que le TPE n'a pas encore rendue. Tout
	 * autre refus se montre (getSendVerdict()).
	 */
	const SEND_KEEP = ['MarketDevice::retry', 'Sale::market.create', 'MarketDevice::owner', 'MarketDevice::disconnected', 'MarketDevice::denied', 'MarketDeviceSetAside::limitReached', 'MarketDevice::chargeWaiting'];

	/**
	 * Les refus de l'acte d'un ticket par doTicket que le même acte, rejoué, rendrait toujours : la clé, le numéro et
	 * le sceau sont figés sur la ligne de l'appareil, et le secret du service ne s'écrit qu'à la prise. La liste est
	 * fermée parce que ce verdict est le seul qui fait oublier l'acte à l'appareil : tout refus qu'elle ne nomme pas
	 * le garde (getTicketVerdict()).
	 */
	const TICKET_REFUSED = ['Sale::marketCorrected', 'MarketDevice::key.check', 'Sale::marketSequence.check', 'MarketDevice::service.required', 'MarketDevice::ticketSeal', 'MarketDevice::ticketUnknown'];

	/**
	 * Les refus d'une demande de ticket par e-mail (doTicketEmail) que la même demande, rejouée, rendrait toujours :
	 * l'appareil cesse alors de l'envoyer et montre que le ticket n'est pas parti. `Sale::ticket.email` est le seul
	 * qu'il propose de corriger, par une autre adresse. La structure non installée en fait partie, son refus ne
	 * changeant pas pendant un marché.
	 */
	const TICKET_EMAIL_REFUSED = ['Sale::ticket.email', 'Sale::marketCorrected', 'MarketDevice::key.check', 'Sale::marketSequence.check', 'MarketDevice::service.required', 'MarketDevice::ticketUnknown', 'MarketDevice::ticketEmailRefused', 'MarketDevice::ticketEmailRequest', 'Structure::notInstalled'];

	/**
	 * Le délai, en secondes, au-delà duquel l'appareil n'attend plus le serveur et fait sans lui : il imprime son propre
	 * ticket quand doCloseTicket n'a pas répondu à temps. Le jeton d'original de la session n'est honoré que dans ce
	 * délai (market:printTicket), sans quoi la vente sortirait un second original en ligne.
	 */
	const SEND_TIMEOUT = 15;

	/**
	 * L'intervalle, en secondes, entre deux pointages demandés par les postes de caisse d'un même marché : chaque
	 * file vidée après une vente par carte en demande un, et chacun lit les transactions du jour chez le prestataire. Un
	 * pointage écarté n'est pas perdu, le suivant reprend tous les règlements du marché.
	 */
	const POINT_INTERVAL = 30;

	/** Ce que l'appareil envoie pour prendre son service : sa clé et son secret, tirés pour ce service seul. */
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['key', 'secret'];
	}

	/** Ce que l'appareil envoie sur lui-même avec chaque vente. */
	public static function getPropertiesSend(): array {
		return ['key', 'pending'];
	}

	/** Ce que l'appareil déclare en rendant son service : son dernier numéro et sa file, qui doit être vide. */
	public static function getPropertiesReturn(): array {
		return ['sequence', 'pending'];
	}

	/** L'envoi porte-t-il la clé d'un appareil, ou l'un des champs qui n'ont de sens qu'avec elle. */
	public static function isSent(array $input): bool {

		foreach(['key', ...self::SEND_PROPERTIES] as $property) {

			if(($input[$property] ?? NULL) !== NULL) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Le maillon que l'appareil pose sur sa vente de séquence `$sequence`, chaîné sur le maillon de la vente
	 * précédente (NULL pour la première). Il n'a pas de clé secrète : il ne protège rien, il permet de voir à
	 * l'envoi qu'une vente a manqué entre deux maillons reçus.
	 */
	public static function chain(?string $chainHashPrevious, int $sequence): string {
		return hash('sha256', $chainHashPrevious.':'.$sequence);
	}

	/**
	 * La forme scellée d'une vente envoyée entière : ce que l'appareil a vendu, réduit à des ids, des entiers et une
	 * heure, sans aucun libellé. Les quantités et les prix unitaires sont en dix-millièmes, les montants en
	 * centimes, comme leurs colonnes les gardent. L'en-tête vient de ce que build() a validé, les lignes et les
	 * règlements de ce que buildContent() a accepté, jamais du corps reçu.
	 *
	 * Une seule forme sert au sceau (seal()), à la mise de côté et à son empreinte : c'est la vente que l'appareil
	 * a scellée qui est gardée, et rien d'autre. Le client n'y entre que si le corps le porte, en id strictement
	 * positif : une vente n'a qu'une forme, et `null` n'en est pas une. Il en va de même de chaque carte passée au
	 * TPE par le poste de caisse (`checkout`), l'id de son envoi, chacune sur son règlement et jamais deux fois. Seule
	 * la session de l'appareil encaisse au TPE avant d'envoyer sa vente (`$acceptCheckout`) : l'API n'a pas d'envoi à
	 * désigner.
	 *
	 * Une vente annulée sur le poste de caisse porte `canceled` à `true`, et seulement à `true`, sur le même modèle
	 * que le client : la clé omise garde les octets d'avant elle. Seule la session de l'appareil annule une vente
	 * réglée (`$acceptCanceled`), et une annulation ne porte pas de carte, une carte payée au TPE ne s'annulant pas.
	 *
	 * L'avoir qu'un poste de caisse envoie pour corriger une vente du marché, la sienne ou celle d'un autre poste,
	 * porte `corrects`, le numéro et le sceau de celle-ci, sur le même modèle. Seule la session de l'appareil corrige (`$acceptCorrects`), et un avoir n'est ni
	 * une annulation ni une carte, la correction d'une carte étant refusée.
	 *
	 * La vente qui remplace la vente corrigée porte `creditNote`, le numéro et le sceau de l'avoir que son poste vient
	 * d'envoyer, pour n'entrer dans le marché qu'avec lui (MarketLib::hasMarketDeviceCreditNote()). Elle n'est ni une
	 * annulation ni un avoir, et se paie par carte comme une autre vente.
	 */
	public static function buildContent(MarketDevice $eMarketDevice, Sale $eSale, array $input, bool $acceptCheckout = FALSE, bool $acceptCanceled = FALSE, bool $acceptCorrects = FALSE): array {

		$eMarketDevice->expects(['key']);
		$eSale->expects(['marketParent', 'marketSequence', 'marketChainHash', 'marketSoldAt']);

		$hasCustomer = array_key_exists('customer', $input);
		$hasCanceled = array_key_exists('canceled', $input);
		$hasCorrects = array_key_exists('corrects', $input);
		$hasCreditNote = array_key_exists('creditNote', $input);

		$acceptItems = self::acceptContentItems($input);
		$acceptPayments = self::acceptList($input['payments'] ?? NULL, SellingSetting::MARKET_SALE_PAYMENTS, fn(array $payment): bool => (
			is_int($payment['method'] ?? NULL) and
			is_int($payment['amount'] ?? NULL)
		));
		$acceptPaymentsCheckout = (
			$acceptPayments === FALSE or
			self::acceptContentCheckout($input['payments'], $acceptCheckout)
		);
		$acceptDiscount = self::acceptContentDiscount($input);
		$acceptCustomer = (
			$hasCustomer === FALSE or
			(is_int($input['customer']) and $input['customer'] > 0)
		);
		$acceptCanceledInput = (
			$hasCanceled === FALSE or
			(
				$acceptCanceled and
				$input['canceled'] === TRUE and
				(
					$acceptPayments === FALSE or
					self::getCheckoutPositions($input) === []
				)
			)
		);
		$acceptCorrectsInput = (
			$hasCorrects === FALSE or
			(
				$acceptCorrects and
				$hasCanceled === FALSE and
				self::isCorrects($input['corrects']) and
				(
					$acceptPayments === FALSE or
					self::getCheckoutPositions($input) === []
				)
			)
		);
		$acceptCreditNoteInput = (
			$hasCreditNote === FALSE or
			(
				$acceptCorrects and
				$hasCanceled === FALSE and
				$hasCorrects === FALSE and
				self::isCorrects($input['creditNote'])
			)
		);

		if($acceptItems === FALSE) {
			Sale::fail('market.items');
		}

		if($acceptPayments === FALSE) {
			Sale::fail('market.payments');
		}

		if($acceptPaymentsCheckout === FALSE) {
			Sale::fail('market.checkout');
		}

		if($acceptDiscount === FALSE) {
			Sale::fail('market.discount');
		}

		if($acceptCustomer === FALSE) {
			Sale::fail('market.customer');
		}

		if($acceptCanceledInput === FALSE) {
			Sale::fail('market.canceled');
		}

		if(($acceptCorrectsInput and $acceptCreditNoteInput) === FALSE) {
			Sale::fail('market.corrects');
		}

		if(($acceptItems and $acceptPayments and $acceptPaymentsCheckout and $acceptDiscount and $acceptCustomer and $acceptCanceledInput and $acceptCorrectsInput and $acceptCreditNoteInput) === FALSE) {
			return [];
		}

		$content = [
			'market' => $eSale['marketParent']['id'],
			'key' => $eMarketDevice['key'],
			'sequence' => $eSale['marketSequence'],
			'chainHash' => $eSale['marketChainHash'],
			'soldAt' => $eSale['marketSoldAt'],
			'discountPercent' => $input['discountPercent'],
			'discountValue' => $input['discountValue'],
			'round' => $input['round'],
		];

		if($hasCustomer) {
			$content['customer'] = $input['customer'];
		}

		if($hasCanceled) {
			$content['canceled'] = TRUE;
		}

		if($hasCorrects) {
			$content['corrects'] = [
				'sequence' => $input['corrects']['sequence'],
				'seal' => $input['corrects']['seal'],
			];
		}

		if($hasCreditNote) {
			$content['creditNote'] = [
				'sequence' => $input['creditNote']['sequence'],
				'seal' => $input['creditNote']['seal'],
			];
		}

		$content['items'] = self::getContentItems($input['items']);

		$content['payments'] = array_map(fn(array $payment): array => self::getContentPayment($payment), $input['payments']);

		return $content;

	}

	/** La vente scellée a-t-elle été annulée sur le poste de caisse : la clé n'est là qu'à `true`. */
	public static function isCanceled(array $content): bool {
		return array_key_exists('canceled', $content);
	}

	/** La vente scellée est-elle l'avoir qui corrige une vente du marché : la clé n'est là que sur l'avoir. */
	public static function isCorrection(array $content): bool {
		return array_key_exists('corrects', $content);
	}

	/** La vente scellée remplace-t-elle la vente qu'un avoir de son poste corrige : la clé n'est là que sur elle. */
	public static function isReplacement(array $content): bool {
		return array_key_exists('creditNote', $content);
	}

	/**
	 * Le numéro et le sceau d'une vente du marché, la vente corrigée ou l'avoir, et rien d'autre. `marketSeal` est
	 * l'empreinte que rend seal().
	 */
	private static function isCorrects(mixed $corrects): bool {

		return (
			is_array($corrects) and
			array_diff(array_keys($corrects), ['sequence', 'seal']) === [] and
			is_int($corrects['sequence'] ?? NULL) and
			$corrects['sequence'] > 0 and
			is_string($corrects['seal'] ?? NULL) and
			preg_match('/^[0-9a-f]{64}$/D', $corrects['seal']) === 1
		);

	}

	/**
	 * Un règlement de la forme scellée, dans son ordre de clés. La carte n'y entre que si le règlement la porte : un
	 * règlement sans carte garde les octets d'avant elle.
	 */
	private static function getContentPayment(array $payment): array {

		$contentPayment = [
			'method' => $payment['method'],
			'amount' => $payment['amount'],
		];

		if(array_key_exists('checkout', $payment)) {
			$contentPayment['checkout'] = $payment['checkout'];
		}

		return $contentPayment;

	}

	/**
	 * Les cartes d'une vente, seulement là où elles s'acceptent : chacune en id strictement positif, et aucune deux
	 * fois, une carte ne payant qu'un règlement. Un `null` n'est pas une carte absente, la clé l'est.
	 */
	private static function acceptContentCheckout(array $payments, bool $acceptCheckout): bool {

		$checkouts = array_column(array_filter($payments, fn(array $payment): bool => array_key_exists('checkout', $payment)), 'checkout');

		if($checkouts === []) {
			return TRUE;
		}

		return (
			$acceptCheckout and
			self::isCheckoutList($checkouts)
		);

	}

	/** Des ids d'envoi strictement positifs, et tous différents : la règle commune au contenu reçu et au contenu relu. */
	private static function isCheckoutList(array $checkouts): bool {

		return (
			array_filter($checkouts, fn(mixed $checkout): bool => (is_int($checkout) and $checkout > 0) === FALSE) === [] and
			count(array_unique($checkouts)) === count($checkouts)
		);

	}

	/** Les positions, parmi les règlements de la forme scellée, de ceux qu'une carte passée au TPE paie. */
	public static function getCheckoutPositions(array $content): array {

		return array_keys(array_filter($content['payments'], fn(array $payment): bool => array_key_exists('checkout', $payment)));

	}

	/**
	 * Les envois au TPE que désigne une forme scellée, dans l'ordre de ses règlements. Une mise de côté d'avant le
	 * lot L2b ne garde que l'en-tête de la vente, sans règlement.
	 */
	public static function getCheckouts(array $content): array {

		if(MarketDeviceSetAsideLib::isHeaderOnly($content)) {
			return [];
		}

		return array_map(fn(int $position): int => $content['payments'][$position]['checkout'], self::getCheckoutPositions($content));

	}

	/**
	 * Le corps d'une vente que l'appareil met en paiement différé, envoyée sur le moment et hors de sa file : ses
	 * lignes, sa remise, son arrondi, son client, le total que le vendeur a vu, en centimes, et l'heure où elle a été
	 * commencée (`createdAt`, facultative, jugée par Sale::properties() comme celle d'une vente encaissée). Lignes et
	 * remise passent les mêmes contrôles que la vente scellée. Le différé n'encaisse rien et ne tire aucun numéro : un
	 * corps qui porte un règlement, un sceau, un numéro, un maillon, une heure de vente ou une file a été écrit pour la
	 * file, et se refuse. Le client absent n'est pas un défaut de forme : MarketLib::createNotPaidFromMarketDevice() le
	 * refuse comme tout client qu'il ne reconnait pas. Un refus est posé en fail et rend un tableau vide.
	 */
	public static function buildNotPaidContent(MarketDevice $eMarketDevice, array $input): array {

		$eMarketDevice->expects(['key']);

		$acceptForm = (array_intersect(['payments', 'marketSeal', 'marketSequence', 'marketChainHash', 'soldAt', 'pending'], array_keys($input)) === []);
		$acceptTotal = (
			is_int($input['total'] ?? NULL) and
			$input['total'] >= 0
		);
		$acceptItems = self::acceptContentItems($input);
		$acceptDiscount = self::acceptContentDiscount($input);
		$acceptCustomer = (
			array_key_exists('customer', $input) === FALSE or
			(is_int($input['customer']) and $input['customer'] > 0)
		);

		if($acceptForm === FALSE) {
			Sale::fail('market.notPaidForm');
		}

		if($acceptTotal === FALSE) {
			Sale::fail('market.notPaidTotal');
		}

		if($acceptItems === FALSE) {
			Sale::fail('market.items');
		}

		if($acceptDiscount === FALSE) {
			Sale::fail('market.discount');
		}

		if($acceptCustomer === FALSE) {
			Sale::fail('market.customer');
		}

		if(($acceptForm and $acceptTotal and $acceptItems and $acceptDiscount and $acceptCustomer) === FALSE) {
			return [];
		}

		return [
			'key' => $eMarketDevice['key'],
			'customer' => $input['customer'] ?? NULL,
			'discountPercent' => $input['discountPercent'],
			'discountValue' => $input['discountValue'],
			'round' => $input['round'],
			'items' => self::getContentItems($input['items']),
			'total' => $input['total'],
			'createdAt' => $input['createdAt'] ?? NULL,
		];

	}

	/**
	 * La vente que le téléphone a encaissée sans pouvoir la sceller et qu'il déclare (décidé le 2026-11-25), sous la
	 * forme scellée et telle qu'il l'envoie, rien n'étant recalculé : sa clé à la place de celle du poste, ni numéro ni
	 * maillon, l'heure de vente que build() a validée, puis le total que le vendeur a vu, en centimes. Lignes, remise et
	 * client passent les contrôles de la vente scellée. Un règlement n'y est pas obligatoire et une carte passée au
	 * TPE n'y entre pas, qu'aucun poste ne peut désigner. Un refus est posé en fail et rend un tableau vide.
	 */
	public static function buildDeclaredContent(Sale $eSale, string $key, array $input): array {

		$eSale->expects(['marketParent', 'marketSoldAt']);

		$payments = $input['payments'] ?? NULL;

		$acceptItems = self::acceptContentItems($input);
		$acceptPayments = (
			$payments === [] or
			(
				self::acceptList($payments, SellingSetting::MARKET_SALE_PAYMENTS, fn(array $payment): bool => (
					is_int($payment['method'] ?? NULL) and
					is_int($payment['amount'] ?? NULL)
				)) and
				self::acceptContentCheckout($payments, FALSE)
			)
		);
		$acceptTotal = is_int($input['total'] ?? NULL);
		$acceptDiscount = self::acceptContentDiscount($input);
		$acceptCustomer = (
			array_key_exists('customer', $input) === FALSE or
			(is_int($input['customer']) and $input['customer'] > 0)
		);

		if($acceptItems === FALSE) {
			Sale::fail('market.items');
		}

		if($acceptPayments === FALSE) {
			MarketDeviceSetAside::fail('payments');
		}

		if($acceptTotal === FALSE) {
			MarketDeviceSetAside::fail('total');
		}

		if($acceptDiscount === FALSE) {
			Sale::fail('market.discount');
		}

		if($acceptCustomer === FALSE) {
			Sale::fail('market.customer');
		}

		if(($acceptItems and $acceptPayments and $acceptTotal and $acceptDiscount and $acceptCustomer) === FALSE) {
			return [];
		}

		$content = [
			'market' => $eSale['marketParent']['id'],
			'key' => $key,
			'sequence' => NULL,
			'chainHash' => NULL,
			'soldAt' => $eSale['marketSoldAt'],
			'discountPercent' => $input['discountPercent'],
			'discountValue' => $input['discountValue'],
			'round' => $input['round'],
		];

		if(array_key_exists('customer', $input)) {
			$content['customer'] = $input['customer'];
		}

		$content['items'] = self::getContentItems($input['items']);
		$content['payments'] = array_map(fn(array $payment): array => self::getContentPayment($payment), $payments);
		$content['total'] = $input['total'];

		return $content;

	}

	/** La vente scellée est-elle une vente déclarée sans sceau : seule elle porte son total. */
	public static function isDeclared(array $content): bool {
		return array_key_exists('total', $content);
	}

	/**
	 * Le contenu d'une vente en cours qu'un poste de caisse partage (lot R17) : ses lignes et sa remise, jugées comme
	 * celles de la vente scellée, et ses règlements déjà saisis, qu'une vente en cours peut ne pas avoir encore. Une
	 * carte payée au TPE y garde l'id de son envoi, qui retient la vente sur son poste de caisse (lot R18). Le client
	 * et le total sont d'autres colonnes de la vente en cours : ils n'entrent pas ici. Un contenu refusé rend un
	 * tableau vide, que build() refuse (MarketDeviceDraft::properties()).
	 */
	public static function buildDraftContent(array $input): array {

		$payments = $input['payments'] ?? NULL;

		$accept = (
			self::acceptContentItems($input) and
			self::acceptContentDiscount($input) and
			(
				$payments === [] or
				(
					self::acceptList($payments, SellingSetting::MARKET_SALE_PAYMENTS, fn(array $payment): bool => (
						is_int($payment['method'] ?? NULL) and
						is_int($payment['amount'] ?? NULL)
					)) and
					self::acceptContentCheckout($payments, TRUE)
				)
			)
		);

		if($accept === FALSE) {
			return [];
		}

		return [
			'discountPercent' => $input['discountPercent'],
			'discountValue' => $input['discountValue'],
			'round' => $input['round'],
			'items' => self::getContentItems($input['items']),
			'payments' => array_map(fn(array $payment): array => self::getContentPayment($payment), $payments),
		];

	}

	/**
	 * Les lignes d'un corps d'appareil. Un entier json reste un entier au décodage : une chaîne ou un flottant ne se
	 * convertit pas, il se refuse, sans quoi deux corps différents rendraient la même forme scellée.
	 */
	private static function acceptContentItems(array $input): bool {

		$isIntegerOrNull = fn(mixed $value): bool => ($value === NULL or is_int($value));

		$items = $input['items'] ?? NULL;

		$acceptItems = self::acceptList($items, SellingSetting::MARKET_SALE_ITEMS, fn(array $item): bool => (
			is_int($item['parent'] ?? NULL) and
			in_array($item['locked'] ?? NULL, [Item::PRICE, Item::NUMBER, Item::UNIT_PRICE], TRUE) and
			is_int($item['number'] ?? NULL) and
			is_int($item['unitPrice'] ?? NULL) and
			$isIntegerOrNull($item['unitPriceInitial'] ?? NULL) and
			is_int($item['price'] ?? NULL) and
			$isIntegerOrNull($item['packaging'] ?? NULL) and
			// ItemLib::preparePricing() divise le montant par le prix unitaire pour déduire la quantité, et par la
			// quantité pour déduire le prix unitaire : un diviseur nul y lève une exception, pas un refus. Un prix
			// unitaire nul sous un montant verrouillé reste une gratuité, qui ne divise rien
			($item['locked'] !== Item::NUMBER or $item['unitPrice'] !== 0) and
			($item['locked'] !== Item::UNIT_PRICE or $item['number'] !== 0)
		));

		// La caisse tient une ligne par article du marché, comme la route des articles d'une vente de caisse
		return (
			$acceptItems and
			count(array_unique(array_column($items, 'parent'))) === count($items)
		);

	}

	/** Les lignes acceptées d'un corps d'appareil, réduites aux clés de la forme scellée et dans son ordre. */
	private static function getContentItems(array $items): array {

		return array_map(fn(array $item): array => [
			'parent' => $item['parent'],
			'locked' => $item['locked'],
			'number' => $item['number'],
			'unitPrice' => $item['unitPrice'],
			'unitPriceInitial' => $item['unitPriceInitial'] ?? NULL,
			'price' => $item['price'],
			'packaging' => $item['packaging'] ?? NULL,
		], $items);

	}

	/** La remise et l'arrondi d'un corps d'appareil, en entiers et en booléen, comme les lignes. */
	private static function acceptContentDiscount(array $input): bool {

		return (
			is_int($input['discountPercent'] ?? NULL) and
			is_int($input['discountValue'] ?? NULL) and
			is_bool($input['round'] ?? NULL)
		);

	}

	/**
	 * Une ligne écrite, ou construite et tarifée, sous la forme scellée de ses lignes. Le retour aux entiers se
	 * fait par round(), le transtypage seul tronquant 12344,9999… en 12344.
	 */
	public static function getContentItem(Item $eItem): array {

		$eItem->expects(['parent', 'locked', 'number', 'unitPrice', 'unitPriceInitial', 'price', 'packaging']);

		return [
			'parent' => $eItem['parent']['id'],
			'locked' => $eItem['locked'],
			'number' => (int)round($eItem['number'] * 10000),
			'unitPrice' => (int)round($eItem['unitPrice'] * 10000),
			'unitPriceInitial' => ($eItem['unitPriceInitial'] === NULL) ? NULL : (int)round($eItem['unitPriceInitial'] * 10000),
			'price' => (int)round($eItem['price'] * 100),
			'packaging' => ($eItem['packaging'] === NULL) ? NULL : (int)round($eItem['packaging'] * 10000),
		];

	}

	/**
	 * Ce que l'écran de vente de l'appareil calcule et juge sans le serveur (lot L3c-vente), lu sur le marché seul :
	 * les bornes des colonnes d'une ligne, les articles du marché par id, les moyens que l'écran propose, le moyen
	 * par défaut de la caisse, l'arrondi permis et les plafonds d'une vente envoyée, et la carte : le moyen SumUp et
	 * les TPE appariés auxquels l'écran l'envoie, `$readers` (`\payment\TerminalLib::getReaders()`). Sans TPE, la carte
	 * SumUp se déclare payée comme un autre moyen.
	 *
	 * Les bornes sont celles de `getBounds()`. Les articles sont en euros, comme le pavé les saisit. Leur remise est
	 * celle que `ItemLib::prepareCreate()` posera sur la ligne vendue, celle du produit, et leur TVA celle que
	 * `Item::fillFromItem()` lui recopiera.
	 */
	public static function getScreen(Sale $eSaleMarket, \Collection $cItemMarket, \Collection $cMethod, array $readers): array {

		$eConfiguration = $eSaleMarket['structure']->conf(Configuration::class);

		$articles = [];

		foreach($cItemMarket as $eItemMarket) {
			$articles[$eItemMarket['id']] = self::getScreenArticle($eItemMarket);
		}

		$methods = $cMethod->getIds();
		$eMethodDefault = \payment\MethodLib::getMarketDefault($eSaleMarket['structure']);
		$method = $eMethodDefault->empty() ? NULL : $eMethodDefault['id'];

		$eMethodCard = $cMethod->find(fn(\payment\Method $eMethod) => $eMethod['fqn'] === \payment\MethodLib::SUMUP_CARD, limit: 1, default: new \payment\Method());
		$eMethodWallet = $cMethod->find(fn(\payment\Method $eMethod) => $eMethod['fqn'] === \payment\MethodLib::WALLET, limit: 1, default: new \payment\Method());

		return [
			'bounds' => self::getBounds(),
			'articles' => $articles,
			'methods' => $methods,
			'cash' => $cMethod->find(fn(\payment\Method $eMethod) => $eMethod['fqn'] === \payment\MethodLib::CASH)->getIds(),
			// Les modes que l'appareil peut mirer dans un avoir, comme \payment\Payment::acceptMarketCorrect()
			'correctable' => $cMethod->find(fn(\payment\Method $eMethod) => in_array($eMethod['fqn'], \payment\MethodLib::CARDS, TRUE) === FALSE)->getIds(),
			'method' => in_array($method, $methods, TRUE) ? $method : NULL,
			'round' => $eConfiguration->acceptRound(),
			// Chaque geste sur les lignes ou la remise arrondit la vente, sans bouton (`SaleLib::acceptRoundAuto()`)
			'roundAuto' => $eConfiguration['marketRoundAuto'],
			'lines' => SellingSetting::MARKET_SALE_ITEMS,
			'payments' => SellingSetting::MARKET_SALE_PAYMENTS,
			// La cagnotte, proposée à un client qui en a une (`customerWallet`), et seulement avec le réseau
			'wallet' => $eMethodWallet->empty() ? NULL : $eMethodWallet['id'],
			'card' => [
				'method' => $eMethodCard->empty() ? NULL : $eMethodCard['id'],
				'readers' => $eMethodCard->empty() ? [] : $readers,
			],
		];

	}

	/**
	 * Un article du marché tel que l'écran de l'appareil le calcule, en euros.
	 */
	public static function getScreenArticle(Item $eItemMarket): array {

		return [
			'vatRate' => $eItemMarket['vatRate'],
			'discountable' => $eItemMarket['product']->empty() ? TRUE : $eItemMarket['product']['discountable'],
			'locked' => $eItemMarket['locked'],
			'unitPrice' => $eItemMarket['unitPrice'],
			'unitPriceInitial' => $eItemMarket['unitPriceInitial'],
			'price' => $eItemMarket['price'],
			'steps' => $eItemMarket['priceSteps'],
		];

	}

	/**
	 * Ce que la grille d'un client change à un article de l'écran de l'appareil : ses prix et ses paliers, dans la
	 * forme de `getScreenArticle()`, que l'écran superpose à l'article du marché.
	 */
	public static function getScreenGrid(Item $eItemMarket): array {

		return array_intersect_key(self::getScreenArticle($eItemMarket), array_flip(self::SCREEN_GRID_PROPERTIES));

	}

	/**
	 * Les bornes des colonnes d'une ligne, lues dans le schéma et rendues en entiers comme la vente scellée les porte :
	 * centimes pour les montants, dix-millièmes pour la quantité, le colis et les prix unitaires.
	 */
	public static function getBounds(): array {

		$toCents = fn(array $range): array => array_map(fn(int|float $value): int => (int)round($value * 100), $range);
		$toTenThousandths = fn(array $range): array => array_map(fn(int|float $value): int => (int)round($value * 10000), $range);

		return [
			'price' => $toCents(Item::model()->getPropertyRange('price')),
			'priceInitial' => $toCents(Item::model()->getPropertyRange('priceInitial')),
			'number' => $toTenThousandths(Item::model()->getPropertyRange('number')),
			'packaging' => $toTenThousandths(Item::model()->getPropertyRange('packaging')),
			'unitPrice' => $toTenThousandths(Item::model()->getPropertyRange('unitPrice')),
			'unitPriceInitial' => $toTenThousandths(Item::model()->getPropertyRange('unitPriceInitial')),
		];

	}

	/**
	 * La vente que l'écran de l'appareil rend en gabarit, une fois, pour la cloner à chaque vente en cours : celle que
	 * `MarketLib::createFromMarket()` ouvrirait, sans client, au prix particulier et en cours, sans id ni ligne.
	 */
	public static function getSaleTemplate(Sale $eSaleMarket): Sale {

		$eSaleMarket->expects(['structure', 'deliveredAt']);

		$e = new Sale([
			'template' => TRUE,
			'customer' => new Customer(),
			'structure' => $eSaleMarket['structure'],
			'profile' => Sale::SALE_MARKET,
			'type' => Customer::PRIVATE,
			'deliveredAt' => $eSaleMarket['deliveredAt'],
			'marketParent' => $eSaleMarket,
			'preparationStatus' => Sale::DRAFT,
			'closed' => FALSE,
			'discountPercent' => 0,
			'discountValue' => 0.0,
			'discountRound' => 0.0,
			// La carte par SumUp n'entre dans le remplacement que sur la décision de l'écran, qui lit les TPE appariés
			'marketReplaceTerminal' => FALSE,
		]);

		$e['taxes'] = $e->getTaxesFromType();

		SaleLib::fillVat($e);

		return $e;

	}

	private static function acceptList(mixed $list, int $limit, \Closure $accept): bool {

		if(
			is_array($list) === FALSE or
			array_is_list($list) === FALSE or
			$list === [] or
			count($list) > $limit
		) {
			return FALSE;
		}

		foreach($list as $value) {

			if(
				is_array($value) === FALSE or
				$accept($value) === FALSE
			) {
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * Les octets que l'appareil scelle et que le serveur recalcule. Les clés sont reposées dans un ordre fixe à
	 * chaque appel, parce que la forme relue d'une colonne json revient réordonnée par MySQL ; une valeur absente
	 * s'écrit `null`, jamais par une clé omise. L'appareil produit les mêmes octets avec JSON.stringify() sur le
	 * même ordre de clés.
	 *
	 * Six clés s'omettent : `customer`, `canceled`, `corrects`, `creditNote`, `checkout` sur un règlement, et `total`,
	 * que seule porte une vente déclarée sans sceau (buildDeclaredContent()). Une vente sans client, ni annulation, ni
	 * correction, ni remplacement, ni carte garde les octets d'avant eux, et une mise de côté déjà scellée sans eux
	 * reste canonique.
	 */
	public static function getCanonical(array $content): string {

		$canonical = [
			'market' => $content['market'],
			'key' => $content['key'],
			'sequence' => $content['sequence'],
			'chainHash' => $content['chainHash'],
			'soldAt' => $content['soldAt'],
			'discountPercent' => $content['discountPercent'],
			'discountValue' => $content['discountValue'],
			'round' => $content['round'],
		];

		if(array_key_exists('customer', $content)) {
			$canonical['customer'] = $content['customer'];
		}

		if(array_key_exists('canceled', $content)) {
			$canonical['canceled'] = $content['canceled'];
		}

		if(array_key_exists('corrects', $content)) {
			$canonical['corrects'] = [
				'sequence' => $content['corrects']['sequence'],
				'seal' => $content['corrects']['seal'],
			];
		}

		if(array_key_exists('creditNote', $content)) {
			$canonical['creditNote'] = [
				'sequence' => $content['creditNote']['sequence'],
				'seal' => $content['creditNote']['seal'],
			];
		}

		$canonical['items'] = array_map(fn(array $item): array => [
			'parent' => $item['parent'],
			'locked' => $item['locked'],
			'number' => $item['number'],
			'unitPrice' => $item['unitPrice'],
			'unitPriceInitial' => $item['unitPriceInitial'],
			'price' => $item['price'],
			'packaging' => $item['packaging'],
		], $content['items']);

		$canonical['payments'] = array_map(fn(array $payment): array => self::getContentPayment($payment), $content['payments']);

		if(array_key_exists('total', $content)) {
			$canonical['total'] = $content['total'];
		}

		return json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

	}

	/**
	 * Le contenu a-t-il exactement les clés de la forme scellée, à chaque niveau. Un contenu relu en base ne les a
	 * plus quand il a été retouché hors du Lib, et getCanonical() ne peut pas le recalculer. Le client, l'annulation,
	 * la correction, le remplacement et la carte, les cinq clés qui s'omettent, ne sont jamais `null` quand ils sont
	 * là : l'annulation ne vaut que `true`, et chaque carte ne paie qu'un règlement. Une vente annulée ou un avoir ne
	 * portent aucune carte, comme buildContent() le refuse à la réception : une carte payée au TPE ne s'annule ni ne se
	 * corrige, et un avoir n'est pas une annulation. Une vente qui remplace n'est ni l'une ni l'autre.
	 */
	public static function isCanonical(mixed $content): bool {

		$hasKeys = fn(mixed $value, array $keys): bool => (
			is_array($value) and
			array_diff(array_keys($value), $keys) === [] and
			array_diff($keys, array_keys($value)) === []
		);

		$hasList = fn(mixed $list, array $keys): bool => (
			is_array($list) and
			array_is_list($list) and
			array_filter($list, fn(mixed $value): bool => $hasKeys($value, $keys) === FALSE) === []
		);

		$keys = ['market', 'key', 'sequence', 'chainHash', 'soldAt', 'discountPercent', 'discountValue', 'round', 'items', 'payments'];

		if(is_array($content) and array_key_exists('customer', $content)) {

			if(is_int($content['customer']) === FALSE or $content['customer'] <= 0) {
				return FALSE;
			}

			$keys[] = 'customer';

		}

		if(is_array($content) and array_key_exists('canceled', $content)) {

			if($content['canceled'] !== TRUE) {
				return FALSE;
			}

			$keys[] = 'canceled';

		}

		if(is_array($content) and array_key_exists('corrects', $content)) {

			if(self::isCorrects($content['corrects']) === FALSE or array_key_exists('canceled', $content)) {
				return FALSE;
			}

			$keys[] = 'corrects';

		}

		if(is_array($content) and array_key_exists('creditNote', $content)) {

			if(self::isCorrects($content['creditNote']) === FALSE or array_key_exists('canceled', $content) or array_key_exists('corrects', $content)) {
				return FALSE;
			}

			$keys[] = 'creditNote';

		}

		if(is_array($content) and array_key_exists('total', $content)) {

			if(is_int($content['total']) === FALSE) {
				return FALSE;
			}

			$keys[] = 'total';

		}

		$isPayment = fn(mixed $payment): bool => (
			$hasKeys($payment, ['method', 'amount']) or
			(
				$hasKeys($payment, ['method', 'amount', 'checkout']) and
				is_int($payment['checkout']) and
				$payment['checkout'] > 0
			)
		);

		if(
			$hasKeys($content, $keys) === FALSE or
			$hasList($content['items'], ['parent', 'locked', 'number', 'unitPrice', 'unitPriceInitial', 'price', 'packaging']) === FALSE or
			is_array($content['payments']) === FALSE or
			array_is_list($content['payments']) === FALSE or
			array_filter($content['payments'], fn(mixed $payment): bool => $isPayment($payment) === FALSE) !== []
		) {
			return FALSE;
		}

		$checkouts = array_column(array_filter($content['payments'], fn(array $payment): bool => array_key_exists('checkout', $payment)), 'checkout');

		return (
			self::isCheckoutList($checkouts) and
			((self::isCanceled($content) === FALSE and self::isCorrection($content) === FALSE) or $checkouts === [])
		);

	}

	/** Le sceau d'une vente envoyée entière, sous le secret que l'appareil a tiré à la prise de son service. */
	public static function seal(string $secret, array $content): string {
		return hash_hmac('sha256', self::getCanonical($content), $secret);
	}

	/**
	 * Les octets que l'appareil scelle pour rendre son service à la séquence `$sequence`. La clé `action` les sépare
	 * de la forme d'une vente, qui commence par `market` : aucun sceau de vente ne vaut pour un rendu. La clé et
	 * l'id sont ceux du service chargé, jamais ceux d'un envoi.
	 */
	public static function getCanonicalReturn(MarketDevice $e, int $sequence): string {

		$e->expects(['id', 'key']);

		return json_encode([
			'action' => 'return',
			'key' => $e['key'],
			'id' => $e['id'],
			'sequence' => $sequence,
		], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

	}

	/** Le sceau du rendu d'un service, sous le même secret que ses ventes. */
	public static function sealReturn(string $secret, MarketDevice $e, int $sequence): string {
		return hash_hmac('sha256', self::getCanonicalReturn($e, $sequence), $secret);
	}

	/**
	 * Les octets que l'appareil scelle pour dire que le ticket de sa vente `$sequence` est sorti. La clé `action`
	 * les sépare d'une vente et sa valeur d'un rendu : aucun autre sceau du service ne vaut pour un ticket. La
	 * séquence et la clé y entrent pour qu'un acte ne ferme ni une autre vente du poste, ni une vente d'un autre
	 * poste du même vendeur.
	 */
	public static function getCanonicalTicket(MarketDevice $e, int $sequence): string {

		$e->expects(['key']);

		return json_encode([
			'action' => 'ticket',
			'key' => $e['key'],
			'sequence' => $sequence,
		], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

	}

	/** Le sceau de l'émission d'un ticket, sous le même secret que les ventes du service. */
	public static function sealTicket(string $secret, MarketDevice $e, int $sequence): string {
		return hash_hmac('sha256', self::getCanonicalTicket($e, $sequence), $secret);
	}

	/**
	 * Les octets que l'appareil scelle pour remplacer le mode d'un règlement de la vente `$sequence` : le règlement
	 * désigné par son mode d'avant `$from`, le mode d'après `$to`, et l'heure du geste.
	 */
	public static function getCanonicalReplace(MarketDevice $e, int $sequence, int $from, int $to, string $replacedAt): string {

		$e->expects(['key']);

		return json_encode([
			'action' => 'replace',
			'key' => $e['key'],
			'sequence' => $sequence,
			'from' => $from,
			'to' => $to,
			'replacedAt' => $replacedAt,
		], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

	}

	/** Le sceau d'un remplacement de mode de règlement, sous le même secret que les ventes du service. */
	public static function sealReplace(string $secret, MarketDevice $e, int $sequence, int $from, int $to, string $replacedAt): string {
		return hash_hmac('sha256', self::getCanonicalReplace($e, $sequence, $from, $to, $replacedAt), $secret);
	}

	/**
	 * Les octets que l'appareil scelle pour remplacer le mode d'un règlement de la vente `$sale` du marché, qu'un autre
	 * poste a pu encaisser (lot R19b) : la vente désignée par son id sous la clé `sale`, que le sceau d'une vente du
	 * poste nomme `sequence`, pour qu'un id et un numéro de même valeur ne se confondent pas.
	 */
	public static function getCanonicalReplaceSale(MarketDevice $e, int $sale, int $from, int $to, string $replacedAt): string {

		$e->expects(['key']);

		return json_encode([
			'action' => 'replace',
			'key' => $e['key'],
			'sale' => $sale,
			'from' => $from,
			'to' => $to,
			'replacedAt' => $replacedAt,
		], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

	}

	public static function sealReplaceSale(string $secret, MarketDevice $e, int $sale, int $from, int $to, string $replacedAt): string {
		return hash_hmac('sha256', self::getCanonicalReplaceSale($e, $sale, $from, $to, $replacedAt), $secret);
	}

	/**
	 * Le secret d'un service, NULL pour un service pris avant le scellement. Il ne se lit qu'ici, par sa propre
	 * sélection, hors de MarketDevice::getSelection().
	 */
	public static function getSecret(MarketDevice $e): ?string {

		return MarketDevice::model()
			->whereId($e)
			->getValue('secret');

	}

	/**
	 * Le service sur lequel porte un geste qui écrit. Ces gestes signent sous une transaction, après avoir ouvert la
	 * base de la structure, ce qui lit la structure entière : l'élément la charge avec lui.
	 */
	public static function getByIdForWrite(?int $id): MarketDevice {

		$select = MarketDevice::getSelection();
		$select['structure'] = \structure\StructureElement::getSelection();
		$select['market'] = ['structure', 'profile'];

		return MarketDevice::model()
			->select($select)
			->whereId($id)
			->get();

	}

	/**
	 * Le service d'une clé sur un marché. Borné à un utilisateur, il ne rend que le service que cet utilisateur a pris :
	 * la session de l'appareil ne dit rien des postes des autres, qu'elle voit comme une clé inconnue.
	 */
	public static function getByKey(Sale $eSaleMarket, string $key, \user\User $eUser = new \user\User()): MarketDevice {

		$eSaleMarket->expects(['structure']);

		return MarketDevice::model()
			->select(MarketDevice::getSelection())
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->whereKey($key)
			->whereUser($eUser, if: $eUser->notEmpty())
			->get();

	}

	/**
	 * Prend un service : une ligne par service, dont `createdAt` est l'heure de prise. La clé est propre au service,
	 * un appareil qui reprend un service en tire une neuve. La même prise renvoyée rend la ligne déjà créée, qui
	 * porte alors `replayed`. Un refus est posé en fail, et la ligne reste sans id.
	 *
	 * Le marché se verrouille en première lecture, et rien d'autre : la clôture le verrouille aussi, donc un
	 * service ne nait pas pendant une clôture, et les plafonds se comptent sur des prises qui se suivent. Une
	 * lecture verrouillante de la clé ne poserait sur une ligne absente qu'un verrou d'intervalle que deux prises
	 * de la même clé tiennent ensemble, et la première qui obtient le marché s'interbloquerait à l'insertion.
	 * Faite après l'attente du marché, la lecture simple voit déjà ce que la prise précédente a validé.
	 *
	 * La clé se cherche avant que l'état du marché soit jugé : une prise dont la réponse s'est perdue, renvoyée
	 * après la fermeture du marché, rend le service qu'elle a pris, comme un envoi renvoyé rend la vente reçue.
	 * Elle ne le rend qu'avec le secret de la première prise (replayCreate()).
	 */
	public static function create(MarketDevice $e): void {

		$e->expects(['structure', 'market', 'key', 'secret', 'user']);

		// La ferme école n'encaisse rien, et ne prend donc aucun service
		if($e['market']->acceptWrite() === FALSE) {
			Sale::fail('market.write');
			return;
		}

		// sign() se connecte sous la transaction, où la base de la structure ne se migre pas
		\structure\StructureLib::connectDatabase($e['structure']);

		MarketDevice::model()->beginTransaction();

		try {

			$eSaleMarketLocked = Sale::model()
				->select(['id', 'structure', 'profile', 'preparationStatus'])
				->whereId($e['market'])
				->getForUpdate();

			$eMarketDeviceSent = self::getByKey($e['market'], $e['key']);

			if($eMarketDeviceSent->notEmpty()) {

				MarketDevice::model()->commit();

				self::replayCreate($e, $eMarketDeviceSent);

				return;

			}

			// Les refus n'ont rien écrit : commit() ne fait que rendre le verrou du marché
			if($eSaleMarketLocked->isMarketSelling() === FALSE) {
				MarketDevice::model()->commit();
				Sale::fail('canNotSell');
				return;
			}

			// Le choix de la caisse se rejuge ici, sous le verrou du marché que la vente en ligne tient aussi
			// (MarketLib::createFromMarket()) : la page et l'API prennent la même règle, et de deux premiers gestes
			// concurrents, un seul reste
			MarketLib::applyDeviceChoice(new \Collection([$eSaleMarketLocked]));

			if($eSaleMarketLocked->acceptMarketDeviceSession() === FALSE) {
				MarketDevice::model()->commit();
				MarketDevice::fail('market.online');
				return;
			}

			$cMarketDevice = MarketDevice::model()
				->select(['status'])
				->whereMarket($e['market'])
				->getCollection();

			// Le plafond des créations se dit en premier : aucun poste de caisse fermé ne le fait redescendre
			if($cMarketDevice->count() >= SellingSetting::MARKET_DEVICE_CREATED) {
				MarketDevice::model()->commit();
				MarketDevice::fail('limitCreated');
				return;
			}

			if($cMarketDevice->find(fn(MarketDevice $eMarketDevice) => $eMarketDevice->isOpen())->count() >= SellingSetting::MARKET_DEVICE_OPEN) {
				MarketDevice::model()->commit();
				MarketDevice::fail('limitOpen');
				return;
			}

			// L'heure de prise est signée : elle se lit avant l'insertion, que le défaut NOW() laisserait sans valeur sur l'élément
			$e['status'] = MarketDevice::OPEN;
			$e['createdAt'] = MarketDevice::model()->now();
			$e['lastSeenAt'] = $e['createdAt'];

			parent::create($e);

			\securing\SignatureLib::sign($e['structure'], \securing\Signature::MARKET_DEVICE, $e['id'], self::getSignatureData($e));

			MarketDevice::model()->commit();

		} catch(\DuplicateException $exception) {

			MarketDevice::model()->rollBack();

			// La même prise envoyée deux fois au même instant : la seconde bute à l'insertion sur la ligne de la
			// première. Relue hors transaction, elle est
			// validée, et la seconde prise est un rejeu comme un autre. Sans ligne à relire, le doublon n'est pas
			// celui d'une prise : l'erreur remonte telle quelle plutôt qu'en clé déjà prise
			$eMarketDeviceTaken = self::getByKey($e['market'], $e['key']);

			if($eMarketDeviceTaken->empty()) {
				throw $exception;
			}

			self::replayCreate($e, $eMarketDeviceTaken);

			return;

		} catch(\Throwable $exception) {

			MarketDevice::model()->rollBack();

			throw $exception;

		}

		$e['replayed'] = FALSE;

	}

	/**
	 * Une prise rejouée rend le service déjà pris, si elle porte le secret de la première, comparé avant que la
	 * ligne en base remplace ce que la prise a posté. Un service sans secret, pris avant le scellement, n'en reçoit
	 * jamais après coup : sa clé se lit par l'API, et quiconque la lit poserait le secret de son choix.
	 */
	private static function replayCreate(MarketDevice $e, MarketDevice $eMarketDeviceSent): void {

		$secret = self::getSecret($eMarketDeviceSent);

		if(
			$secret === NULL or
			hash_equals($secret, $e['secret']) === FALSE
		) {
			MarketDevice::fail('secret.taken');
			return;
		}

		// Un service rendu ne se rouvre pas : son histoire, signée, ne se réécrit jamais
		if($eMarketDeviceSent->isOpen() === FALSE) {
			MarketDevice::fail('key.returned');
			return;
		}

		$e->merge($eMarketDeviceSent);
		$e['replayed'] = TRUE;

	}

	/**
	 * Rend un service. L'appareil déclare son dernier numéro et sa file vide : le rendu est refusé tant qu'une
	 * vente reste à envoyer, et figé ensuite. Les envois qui arrivent encore sont mis de côté
	 * (MarketDeviceSetAsideLib::create()). Le rendu renvoyé sur un service déjà rendu rend la ligne, qui porte
	 * alors `replayed`, sans second maillon. Il est possible sur un marché fini.
	 *
	 * Rien ne réserve le rendu à celui qui a pris le service, à la différence des envois : il ne fait que clore une
	 * file vide. Les routes de la session le réservent au preneur et aux gérants (MarketDevice::canReturn()).
	 *
	 * Ce rendu vient d'ailleurs que de l'appareil qui tient le service, par l'écran d'un gérant ou par l'API : il est
	 * refusé tant que le poste retient une vente en cours (MarketDeviceDraftLib::getHeldByMarketDevice()), que
	 * l'appareil absent n'a pas pu terminer et que le rendu effacerait.
	 *
	 * L'auteur est reçu comme à la clôture (close()) : il entre dans la donnée signée, celui qui a pris le service
	 * depuis son appareil ou celui qui le déclare rendu à sa place, et un rendu rejoué garde le premier.
	 */
	public static function returnService(MarketDevice $e, array $input, \user\User $eUser): void {

		$e->expects(['id', 'structure']);

		$eMarketDeviceDeclared = new MarketDevice();

		if(self::buildReturn($eMarketDeviceDeclared, $input)) {

			\payment\TerminalLib::synchronizeByMarketDevice($e);

			self::writeReturn($e, $eMarketDeviceDeclared, $eUser, TRUE);

		}

	}

	/**
	 * Le rendu par l'appareil qui tient le service, scellé sous son secret (chantier caisse, lot L3c) : un onglet ou
	 * un script du même compte sans la CryptoKey ne rend pas en silence un service dont la file n'est pas partie.
	 * Le sceau se juge sur la séquence que build() a construite, celle que le rendu compare ensuite, et avant toute
	 * écriture. Un service pris sans secret n'a rien sous quoi sceller : il ne se rend que déclaré fermé.
	 *
	 * Ses ventes en cours s'effacent avec lui, sans refus : l'appareil qui rend les a sous les yeux.
	 */
	public static function returnServiceSealed(MarketDevice $e, array $input, string $seal, \user\User $eUser): void {

		$e->expects(['id', 'key', 'structure']);

		$eMarketDeviceDeclared = new MarketDevice();

		if(self::buildReturn($eMarketDeviceDeclared, $input) === FALSE) {
			return;
		}

		$secret = self::getSecret($e);

		if(
			$secret === NULL or
			hash_equals(self::sealReturn($secret, $e, $eMarketDeviceDeclared['sequence']), $seal) === FALSE
		) {
			MarketDevice::fail('returnSeal');
			return;
		}

		\payment\TerminalLib::synchronizeByMarketDevice($e);

		self::writeReturn($e, $eMarketDeviceDeclared, $eUser, FALSE);

	}

	private static function buildReturn(MarketDevice $eMarketDeviceDeclared, array $input): bool {

		$lMarketDevice = new \PropertyList('return');
		$eMarketDeviceDeclared->build(self::getPropertiesReturn(), $input, $lMarketDevice);

		return ($lMarketDevice->getInvalid() === []);

	}

	/**
	 * `$remote` dit que le rendu ne vient pas de l'appareil qui tient le service.
	 */
	private static function writeReturn(MarketDevice $e, MarketDevice $eMarketDeviceDeclared, \user\User $eUser, bool $remote): void {

		\structure\StructureLib::connectDatabase($e['structure']);

		MarketDevice::model()->beginTransaction();

		try {

			$eMarketDeviceLocked = MarketDevice::model()
				->select(MarketDevice::getSelection())
				->whereId($e)
				->getForUpdate();

			if($eMarketDeviceLocked->isOpen() === FALSE) {

				MarketDevice::model()->commit();

				self::mergeLocked($e, $eMarketDeviceLocked);
				$e['replayed'] = TRUE;

				return;

			}

			// Une carte qui attend sur le TPE se paie ou s'annule avant que le poste ne se ferme : sa vente n'existe que
			// sur l'appareil. L'envoi se lit sous le verrou du poste, que son envoi prend aussi
			$chargingAt = \payment\TerminalLib::getSentAtByMarketDevice($e, forUpdate: TRUE);

			if($chargingAt !== NULL) {
				MarketDevice::model()->commit();
				MarketDevice::fail('returnCharging', [$chargingAt]);
				return;
			}

			if(
				$eMarketDeviceDeclared['sequence'] !== $eMarketDeviceLocked['sequence'] or
				$eMarketDeviceDeclared['pending'] !== 0
			) {
				MarketDevice::model()->commit();
				MarketDevice::fail('pending.notEmpty');
				return;
			}

			// Sous le verrou du poste, que le partage et le transfert prennent avant ses ventes en cours : aucune ne lui
			// arrive entre cette lecture et l'effacement. Sous la coupure, plus aucun poste ne la termine ni ne la transfère :
			// le poste fermé à distance l'efface, comme la clôture (décidé le 2026-12-08)
			if(
				$remote and
				SellingSetting::isMarketDeviceActive() and
				MarketDeviceDraftLib::getHeldByMarketDevice($e)->notEmpty()
			) {
				MarketDevice::model()->commit();
				MarketDevice::fail('returnDraftsHeld');
				return;
			}

			$eMarketDeviceLocked['status'] = MarketDevice::RETURNED;
			$eMarketDeviceLocked['pending'] = 0;
			$eMarketDeviceLocked['returnedAt'] = MarketDevice::model()->now();
			$eMarketDeviceLocked['returnedBy'] = $eUser;
			$eMarketDeviceLocked['lastSeenAt'] = $eMarketDeviceLocked['returnedAt'];

			MarketDevice::model()
				->select(['status', 'pending', 'returnedAt', 'returnedBy', 'lastSeenAt'])
				->update($eMarketDeviceLocked);

			MarketDeviceDraftLib::deleteByMarketDevice($e);

			\securing\SignatureLib::sign($e['structure'], \securing\Signature::MARKET_DEVICE, $e['id'], self::getSignatureData($eMarketDeviceLocked));

			MarketDevice::model()->commit();

		} catch(\Throwable $exception) {

			MarketDevice::model()->rollBack();

			throw $exception;

		}

		self::mergeLocked($e, $eMarketDeviceLocked);
		$e['replayed'] = FALSE;

		// Une carte que ce poste a encaissée sans vente entre aux cartes à vérifier, maintenant qu'il est rendu
		self::notifyCards(new Sale(['id' => $eMarketDeviceLocked['market']['id'], 'structure' => $e['structure']]));

	}

	/**
	 * Porte sur l'élément de l'appelant la ligne relue sous verrou, sauf le marché et la structure : un service ne
	 * change jamais ni de l'un ni de l'autre, et l'appelant les a chargés pour ce qu'il rend après le geste.
	 */
	private static function mergeLocked(MarketDevice $e, MarketDevice $eMarketDeviceLocked): void {
		$e->merge($eMarketDeviceLocked->extracts(array_diff(MarketDevice::getSelection(), ['market', 'structure'])));
	}

	/**
	 * Une écriture signée peut s'interbloquer avec une autre, surtout à la première signature d'une source : MySQL
	 * défait alors l'une des deux, et l'appelant renvoie la sienne après une attente. L'interblocage sort en
	 * \DeadLockException d'une écriture, ou en \PDOException de code 1213 d'une lecture verrouillante. Rien n'est
	 * rejoué ici : un renvoi immédiat entretiendrait l'interblocage. MySQL a défait la transaction, et rollBack()
	 * remet la pile du cadriciel d'accord avec lui, sans effet quand sign() l'a déjà vidée. Le refus `retry` dit à
	 * l'appelant de renvoyer : l'API le traduit en 409, la session de l'appareil le reçoit comme tout autre refus.
	 */
	public static function writeOrFail(\Closure $write): void {

		try {
			$write();
		} catch(\DeadLockException $exception) {
			self::failRetry();
		} catch(\PDOException $exception) {

			if(
				$exception->errorInfo === NULL or
				$exception->errorInfo[1] !== 1213
			) {
				throw $exception;
			}

			self::failRetry();

		}

	}

	/**
	 * Le pointage d'un marché après une vente payée par carte sur un poste de caisse. L'appareil n'en donne
	 * qu'une indication (`point` de doSend), donc tout se rejuge ici : un compte à pointer sur la structure, un
	 * règlement par carte encaissé sur le marché, et l'intervalle du marché, pris en dernier pour qu'une demande sans
	 * objet ne retarde pas la suivante.
	 */
	public static function pointAfterPaid(Sale $eSaleMarket): void {

		$eSaleMarket->expects(['id', 'structure']);

		if(
			\payment\TerminalLib::acceptPointing($eSaleMarket['structure']) === FALSE or
			self::hasCardPaid($eSaleMarket) === FALSE or
			self::acceptPointInterval($eSaleMarket) === FALSE
		) {
			return;
		}

		\payment\TerminalLib::pointAfterPaid($eSaleMarket);

	}

	/** Le marché porte-t-il un règlement par carte encaissé, le seul que le pointage rapproche d'une transaction du prestataire. */
	public static function hasCardPaid(Sale $eSaleMarket): bool {

		$mSale = new SaleModel()
			->select('id')
			->whereStructure($eSaleMarket['structure'])
			->whereMarketParent($eSaleMarket)
			->whereProfile(Sale::SALE_MARKET);

		$cMethod = new \Collection();

		foreach([\payment\MethodLib::SUMUP_CARD, \payment\MethodLib::CARD] as $fqn) {

			$eMethod = \payment\MethodLib::getByFqn($eSaleMarket['structure'], $fqn);

			if($eMethod->notEmpty()) {
				$cMethod[] = $eMethod;
			}

		}

		if($cMethod->empty()) {
			return FALSE;
		}

		return \payment\Payment::model()
			->whereStructure($eSaleMarket['structure'])
			->whereSale('IN', $mSale->getSql())
			->whereMethod('IN', $cMethod)
			->whereStatus(\payment\Payment::PAID)
			->exists();

	}

	/**
	 * Prend l'intervalle de pointage du marché, ou dit qu'il court encore. La clé n'est jamais effacée : son
	 * expiration est l'intervalle.
	 */
	public static function acceptPointInterval(Sale $eSaleMarket): bool {
		return \Cache::redis()->add('market-device-point-'.$eSaleMarket['id'], 1, self::POINT_INTERVAL);
	}

	/**
	 * Ce que l'appareil fait de la vente qu'il vient d'envoyer par la session, décidé ici pour qu'il n'en tienne
	 * aucune liste : `received`, reçue ou rejouée, elle quitte la file ; `setAside`, gardée entière hors des totaux,
	 * elle la quitte aussi ; `keep`, elle reste et se renvoie ; `show`, le refus s'affiche.
	 */
	public static function getSendVerdict(\FailWatch $fw, Sale $eSale): string {

		if($fw->ok()) {
			return $eSale->exists() ? 'received' : 'setAside';
		}

		foreach(self::SEND_KEEP as $fail) {

			if($fw->has($fail)) {
				return 'keep';
			}

		}

		return 'show';

	}

	/**
	 * Ce que l'appareil fait de l'acte du ticket qu'il vient de poster seul par doTicket, décidé ici pour qu'il n'en
	 * tienne aucune liste : `taken`, le serveur l'a pris ; `refused`, il ne le prendra jamais (TICKET_REFUSED) ;
	 * `keep`, il repartira au prochain envoi. Un refus de SEND_KEEP se garde pour la même raison qu'une vente, un autre
	 * compte connecté dans le même navigateur compris : rien de cela ne tient à l'acte.
	 */
	public static function getTicketVerdict(\FailWatch $fw, bool $ticket): string {
		return self::getActVerdict($fw, $ticket, self::TICKET_REFUSED);
	}

	/** Ce que l'appareil fait de la demande de ticket par e-mail qu'il vient de poster par doTicketEmail, sous les verdicts du ticket. */
	public static function getTicketEmailVerdict(\FailWatch $fw, bool $sent): string {
		return self::getActVerdict($fw, $sent, self::TICKET_EMAIL_REFUSED);
	}

	/**
	 * Ce que l'appareil fait du remplacement d'un mode de règlement qu'il vient de poster par doReplacePayment, sous
	 * les mêmes verdicts que le ticket (getTicketVerdict()). Tout refus hors de SEND_KEEP est définitif : un
	 * remplacement oublié laisse au règlement son ancien mode, que la trace du poste dit refusé, quand un ticket oublié
	 * laisserait le serveur ignorer qu'un original est sorti.
	 */
	public static function getReplaceVerdict(\FailWatch $fw, bool $replaced): string {

		$fails = array_map(fn(array $fail): string => $fail[1], $fw->get());

		return self::getActVerdict($fw, $replaced, $fails);

	}

	/**
	 * Les règlements de la vente `$eSale` tels que le serveur les porte, dans la forme où l'appareil garde ceux d'une
	 * vente, pour le poste dont le remplacement depuis le mode `$eMethodFrom` vient d'être refusé (lot R19c) : il montre
	 * alors le mode réel, qu'un autre poste de caisse a pu poser entre-temps. Chacun porte sous `replaces` tous les
	 * remplacements que l'historique garde, les siens comme ceux des autres postes, le nom de son mode, que le gabarit de
	 * l'appareil peut ne pas connaitre, et `target` désigne celui que visait le poste : le règlement qui porte encore le
	 * mode d'avant, ou celui qu'un remplacement en a fait venir, plusieurs gestes ayant pu le suivre. `external` dit
	 * le règlement que le prestataire identifie (`isExternallyLinked()`, l'identifiant posé par le pointage SumUp
	 * compris), qui ne se remplace plus (\payment\Payment::acceptMarketReplaceMethod()).
	 */
	public static function getReplacePayments(Sale $eSale, \payment\Method $eMethodFrom): array {

		$cPayment = \payment\PaymentTransactionLib::getAll($eSale);
		$ccHistory = HistoryLib::getPaymentMethodReplacedBySale($eSale);

		$ePaymentTarget = \payment\PaymentMarketLib::getByMethod($cPayment, $eMethodFrom);

		if($ePaymentTarget->empty()) {

			$eMethodFrom = \payment\MethodLib::getById($eMethodFrom['id'], ['name']);

			if($eMethodFrom->notEmpty()) {
				$ePaymentTarget = $cPayment->find(fn(\payment\Payment $ePayment): bool => (
					$ccHistory->offsetExists($ePayment['id']) and
					$ccHistory[$ePayment['id']]->contains(fn(History $eHistory): bool => $eHistory['comment'] === $eMethodFrom['name'])
				), limit: 1, default: new \payment\Payment());
			}

		}

		$payments = [];

		foreach($cPayment as $ePayment) {

			$cHistory = $ccHistory->offsetExists($ePayment['id']) ? $ccHistory[$ePayment['id']] : new \Collection();

			$payments[] = [
				'method' => $ePayment['method']['id'],
				'methodName' => $ePayment['method']['name'],
				'amount' => (int)round($ePayment['amountIncludingVat'] * 100),
				'replaces' => $cHistory->makeArray(fn(History $eHistory): array => [
					'fromName' => $eHistory['comment'],
					'replacedAt' => $eHistory['date'],
				]),
				'target' => $ePayment->is($ePaymentTarget),
				'external' => $ePayment->isExternallyLinked(),
			];

		}

		return $payments;

	}

	private static function getActVerdict(\FailWatch $fw, bool $taken, array $refused): string {

		if($taken) {
			return 'taken';
		}

		foreach(self::SEND_KEEP as $fail) {

			if($fw->has($fail)) {
				return 'keep';
			}

		}

		foreach($refused as $fail) {

			if($fw->has($fail)) {
				return 'refused';
			}

		}

		return 'keep';

	}

	/**
	 * Un acte refusé pour de bon laisse le serveur ignorer qu'un original est sorti de l'appareil : cette ligne en est
	 * la seule trace, puisque l'appareil cesse de l'envoyer et que le poste se libère sans bruit. Elle ne porte que le
	 * marché, la clé et le numéro postés, et le refus. Elle va au journal de la structure et rien ne s'en affiche :
	 * l'appareil lit la réponse en JSON, et une sortie devant lui ferait garder l'acte et bloquer le suivant.
	 */
	public static function logTicketRefused(Sale $eSaleMarket, string $key, int $sequence, \FailWatch $fw): void {

		// La clé est celle que l'appareil a postée, refusée parfois justement parce qu'elle n'a pas la forme d'une clé
		[, $keyMax] = MarketDevice::model()->getPropertyRange('key');

		// Le journal vit dans la base de la structure, et la vente du marché dans la base commune
		\structure\StructureLib::connectDatabase($eSaleMarket['structure']);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_SELLING_MARKET_DEVICE_TICKET_REFUSED, [
			'market' => $eSaleMarket,
			'key' => mb_substr($key, 0, $keyMax),
			'sequence' => $sequence,
			'fail' => $fw->getLast(),
		]);

	}

	private static function failRetry(): void {

		MarketDevice::model()->rollBack();

		MarketDevice::fail('retry');

	}

	/**
	 * Les services encore ouverts du marché, verrouillés jusqu'à la fin de la transaction de l'appelant, qui tient
	 * déjà le marché : c'est l'ordre de la prise (create()), et un rendu ou une mise de côté qui tient son appareil
	 * attend ici sans jamais croiser la clôture.
	 */
	public static function lockOpenByMarket(Sale $eSaleMarket): \Collection {

		return MarketDevice::model()
			->select(MarketDevice::getSelection())
			->whereMarket($eSaleMarket)
			->whereStatus(MarketDevice::OPEN)
			->option('for-update')
			->getCollection(index: 'id');

	}

	/**
	 * Les vendeurs que l'écran peut nommer pour des postes de caisse, un par compte, lus pour des postes chargés sans
	 * leur vendeur (lockOpenByMarket()).
	 */
	public static function getSellersNamed(\Collection $cMarketDevice): \Collection {

		$cMarketDeviceSeller = MarketDevice::model()
			->select([
				'user' => ['firstName', 'lastName', 'status']
			])
			->whereId('IN', $cMarketDevice->getIds())
			->getCollection();

		return self::nameSellers($cMarketDeviceSeller);

	}

	/**
	 * Les vendeurs de postes chargés avec leur vendeur (`user` : firstName, lastName, status), un par compte. Un compte
	 * fermé ne se nomme plus, et la liste rendue est alors vide plutôt que partielle : une phrase qui nommerait les
	 * autres laisserait croire qu'elle les compte tous.
	 */
	public static function nameSellers(\Collection $cMarketDevice): \Collection {

		$cUser = new \Collection();

		foreach($cMarketDevice as $eMarketDevice) {

			if($eMarketDevice['user']['status'] === \user\User::CLOSED) {
				return new \Collection();
			}

			$cUser[$eMarketDevice['user']['id']] = $eMarketDevice['user'];

		}

		return $cUser;

	}

	/**
	 * Ce que les écrans des postes de caisse lisent d'un poste, colonne par colonne : ni la clé, ni le secret, ni
	 * la chaîne, qu'un vendeur qui voit la liste n'a pas à recevoir. Le nombre de ventes reçues se compte en une
	 * requête groupée pour toute la collection.
	 */
	private static function getSelectionScreen(): array {

		return [
			'id', 'structure', 'status', 'sequence', 'createdAt', 'lastSeenAt', 'returnedAt', 'closedAt', 'lostAt',
			// La clôture automatique passe à minuit (selling/cron/sale:auto) : elle clôt le marché de la veille au soir
			'closedNight' => new \Sql('DATE(m1.closedAt - INTERVAL 12 HOUR)'),
			'market' => ['profile', 'preparationStatus'],
			'user' => ['firstName', 'lastName', 'vignette', 'status'],
			'closedBy' => ['firstName', 'lastName'],
			'sales' => self::getSelectionSales()
		];

	}

	/**
	 * Les ventes reçues d'un poste, celles qu'il a fait entrer dans le marché : une vente mise de côté n'est pas une
	 * vente, et n'y entre pas. La page Postes de caisse les compte ainsi pour chaque poste.
	 */
	private static function getSelectionSales(): SaleModel {

		return Sale::model()
			->group(['marketDevice'])
			->delegateProperty('marketDevice', new \Sql('COUNT(*)', 'int'), fn($value) => $value ?? 0);

	}

	/** Les postes que le marché a jamais eus, ouverts, fermés ou perdus. */
	public static function countByMarket(Sale $eSaleMarket): int {

		return MarketDevice::model()
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->count();

	}

	/** Les postes ouverts du marché, ceux que la clôture constatera. */
	public static function getOpenByMarket(Sale $eSaleMarket): \Collection {

		return MarketDevice::model()
			->select(self::getSelectionScreen())
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->whereStatus(MarketDevice::OPEN)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Le nombre des postes de caisse que compte la pastille, sur chaque page de la caisse : les mêmes que la page Postes de
	 * caisse liste comme ouverts (getOpenNotLostByMarket()).
	 */
	public static function countOpenNotLostByMarket(Sale $eSaleMarket): int {

		return MarketDevice::model()
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->whereStatus(MarketDevice::OPEN)
			->whereLostAt(NULL)
			->count();

	}

	/**
	 * Les postes ouverts du marché que personne n'a déclarés perdus, ceux de la page Postes de caisse. La clôture, elle,
	 * constate aussi un poste perdu (getOpenByMarket()) : il n'est pas fermé.
	 */
	public static function getOpenNotLostByMarket(Sale $eSaleMarket): \Collection {

		return MarketDevice::model()
			->select(self::getSelectionScreen())
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->whereStatus(MarketDevice::OPEN)
			->whereLostAt(NULL)
			->sort(['id' => SORT_DESC])
			->getCollection(index: 'id');

	}

	/**
	 * Les cartes à vérifier d'un marché, ce que le gérant rapproche à la main : celles qu'un poste fermé a encaissées
	 * sans vente (`\payment\TerminalLib::getCardsUnpaid()`), et les ventes mises de côté dont la carte est déjà
	 * comptée dans une vente du même poste (`eSaleTaken`). Ces dernières se cherchent parmi les ventes en attente du
	 * marché (`MarketDeviceSetAsideLib::getWaitingByMarket()`), que l'écran des postes lit de toute façon pour les montrer.
	 *
	 * Le décompte vient avec, que l'écran présente sans le calculer : `count` pour toutes, `uncertain` pour les cartes
	 * dont l'encaissement est incertain, et `substitutes` pour celles qu'une vente mise de côté peut prendre pour sienne.
	 *
	 * @return array{cards: array, cMarketDeviceSetAside: \Collection, count: int, uncertain: int, substitutes: int}
	 */
	public static function getCardsToVerify(Sale $eSaleMarket, \Collection $cMarketDeviceSetAsideWaiting): array {

		$cards = \payment\TerminalLib::getCardsUnpaid($eSaleMarket);
		// Une vente enregistrée à la clôture depuis sa copie et renvoyée ensuite par la tablette est une seule vente : sa
		// carte est comptée une fois, par la vente enregistrée (MarketLib::recordFromMarketDeviceDraft())
		$cMarketDeviceSetAside = $cMarketDeviceSetAsideWaiting->find(fn(MarketDeviceSetAside $e) => (
			$e['eSaleTaken']->notEmpty() and
			$e['recordedAtClose'] === FALSE
		));

		// Les cartes qu'une vente mise de côté peut prendre pour sienne, que le gérant y rattache (lot carte-libre)
		$checkoutsSubstitute = [];

		foreach($cMarketDeviceSetAsideWaiting as $eMarketDeviceSetAsideWaiting) {
			$checkoutsSubstitute = array_merge($checkoutsSubstitute, array_keys($eMarketDeviceSetAsideWaiting['cardsSubstitute']));
		}

		return [
			'cards' => $cards,
			'cMarketDeviceSetAside' => $cMarketDeviceSetAside,
			'count' => count($cards) + $cMarketDeviceSetAside->count(),
			'uncertain' => count(array_filter($cards, fn(array $card): bool => $card['uncertain'])),
			'substitutes' => count(array_intersect(array_keys($cards), $checkoutsSubstitute)),
		];

	}

	/**
	 * Aucune carte à vérifier, pour qui ne les lit pas : la forme de getCardsToVerify().
	 */
	public static function getCardsNone(): array {

		return [
			'cards' => [],
			'cMarketDeviceSetAside' => new \Collection(),
			'count' => 0,
			'uncertain' => 0,
			'substitutes' => 0,
		];

	}

	/**
	 * Annonce aux administrateurs les cartes à vérifier du marché, quand il en a. Toujours après le commit de l'appelant :
	 * la carte n'entre au signal qu'une fois le geste validé, et emit() avale toute erreur, qu'une transaction
	 * ouverte laisserait défaire le geste sans rien dire (MarketDeviceSetAsideLib::create()).
	 */
	public static function notifyCards(Sale $eSaleMarket): void {

		$eSaleMarket->expects(['structure']);

		$cards = self::getCardsToVerify($eSaleMarket, MarketDeviceSetAsideLib::getWaitingByMarket($eSaleMarket));

		if($cards['count'] > 0) {
			NotificationLib::marketDeviceCard($eSaleMarket['structure'], $eSaleMarket);
		}

	}

	/**
	 * Annonce les cartes à vérifier des marchés que le lot `$cSale` vient d'annuler, comme la clôture le fait des siens
	 * (`MarketLib::doClose()`). Le statut se lit sur l'élément, que l'annulation ne pose qu'une fois écrite : un refus le
	 * laisse tel qu'il était. Après le commit, pour la raison de `notifyCards()`.
	 */
	public static function notifyCardsCanceled(\Collection $cSale): void {

		foreach($cSale as $eSale) {

			if(
				$eSale->isMarket() and
				$eSale['preparationStatus'] === Sale::CANCELED
			) {
				self::notifyCards($eSale);
			}

		}

	}

	/**
	 * Les postes du marché fermés ou déclarés perdus depuis `SellingSetting::MARKET_DEVICE_ENDED_DAYS` jours, le plus
	 * récent d'abord. Un poste perdu puis fermé finit à sa fermeture : il ne porte plus que celle-ci.
	 */
	public static function getEndedByMarket(Sale $eSaleMarket, ?int $limit = NULL): \Collection {

		return self::whereEnded(MarketDevice::model(), $eSaleMarket)
			->select(self::getSelectionScreen())
			->sort(new \Sql('COALESCE(m1.returnedAt, m1.lostAt) DESC, m1.id DESC'))
			->getCollection(0, $limit, index: 'id');

	}

	public static function countEndedByMarket(Sale $eSaleMarket): int {

		return self::whereEnded(MarketDevice::model(), $eSaleMarket)->count();

	}

	private static function whereEnded(MarketDeviceModel $mMarketDevice, Sale $eSaleMarket): MarketDeviceModel {

		$since = date('Y-m-d H:i:s', \Clock::shift('-'.SellingSetting::MARKET_DEVICE_ENDED_DAYS.' days'));

		return $mMarketDevice
			->whereStructure($eSaleMarket['structure'])
			->whereMarket($eSaleMarket)
			->or(
				fn() => $this
					->whereStatus(MarketDevice::RETURNED)
					->whereReturnedAt('>=', $since),
				fn() => $this
					->whereStatus(MarketDevice::OPEN)
					->whereLostAt('>=', $since)
			);

	}

	/**
	 * Constate, à la clôture du marché, les services restés ouverts que l'appelant vient de verrouiller
	 * (lockOpenByMarket()) : l'heure, qui a clôturé sans eux (personne pour la clôture automatique), le dernier
	 * numéro reçu et les ventes que l'appareil déclarait encore en attente. Le constat se signe en maillon de chaque
	 * service. La séquence qui avance ensuite, sur un envoi mis de côté, ne le change pas.
	 */
	public static function close(\Collection $cMarketDevice, \user\User $eUser): void {

		if($cMarketDevice->empty()) {
			return;
		}

		$now = MarketDevice::model()->now();

		foreach($cMarketDevice as $eMarketDevice) {

			$eMarketDevice['closedAt'] = $now;
			$eMarketDevice['closedBy'] = $eUser;
			$eMarketDevice['closedSequence'] = $eMarketDevice['sequence'];
			$eMarketDevice['closedPending'] = $eMarketDevice['pending'];

			MarketDevice::model()
				->select(['closedAt', 'closedBy', 'closedSequence', 'closedPending'])
				->update($eMarketDevice);

			MarketDeviceDraftLib::deleteByMarketDevice($eMarketDevice);

			\securing\SignatureLib::sign($eMarketDevice['structure'], \securing\Signature::MARKET_DEVICE, $eMarketDevice['id'], self::getSignatureData($eMarketDevice));

		}

	}

	/**
	 * Déclare perdu un appareil qui manquait à la clôture et n'a pas rendu son service depuis, sans motif écrit :
	 * un texte libre entrerait dans la donnée signée. L'état se juge sur la ligne verrouillée, un rendu ou une
	 * autre déclaration ayant pu être validés depuis la lecture de l'appelant.
	 *
	 * L'auteur est reçu comme à la clôture (close()) : il entre dans la donnée signée, et un appel hors d'une
	 * requête connectée ne doit pas le signer vide sans que rien le dise.
	 */
	public static function declareLost(MarketDevice $e, \user\User $eUser): void {

		$e->expects(['id', 'structure']);

		// sign() se connecte sous la transaction, où la base de la structure ne se migre pas
		\structure\StructureLib::connectDatabase($e['structure']);

		MarketDevice::model()->beginTransaction();

		try {

			$eMarketDeviceLocked = MarketDevice::model()
				->select(MarketDevice::getSelection())
				->whereId($e)
				->getForUpdate();

			// Rien n'est écrit : commit() ne fait que rendre le verrou de l'appareil
			if($eMarketDeviceLocked->acceptDeclareLost() === FALSE) {
				MarketDevice::model()->commit();
				MarketDevice::fail('lost');
				return;
			}

			$eMarketDeviceLocked['lostAt'] = MarketDevice::model()->now();
			$eMarketDeviceLocked['lostBy'] = $eUser;

			MarketDevice::model()
				->select(['lostAt', 'lostBy'])
				->update($eMarketDeviceLocked);

			MarketDeviceDraftLib::deleteByMarketDevice($e);

			\securing\SignatureLib::sign($e['structure'], \securing\Signature::MARKET_DEVICE, $e['id'], self::getSignatureData($eMarketDeviceLocked));

			MarketDevice::model()->commit();

		} catch(\Throwable $exception) {

			MarketDevice::model()->rollBack();

			throw $exception;

		}

		self::mergeLocked($e, $eMarketDeviceLocked);

	}

	/**
	 * La donnée signée d'un service. La séquence avance à chaque vente reçue : signée pendant le service, elle
	 * poserait un maillon par vente. Elle n'entre qu'au rendu, après lequel le service ne bouge plus.
	 *
	 * L'auteur du rendu et les constats de clôture et de perte n'entrent que posés : la donnée d'un service qui n'en
	 * a pas reste celle qu'il a signée avant qu'ils existent, et chaque maillon antérieur se recalcule à l'identique.
	 */
	public static function getSignatureData(MarketDevice $e): array {

		$e->expects(['id', 'market', 'key', 'user', 'status', 'sequence', 'createdAt', 'returnedAt', 'returnedBy', 'closedAt', 'closedBy', 'closedSequence', 'closedPending', 'lostAt', 'lostBy']);

		$data = [
			'id' => $e['id'],
			'market' => $e['market']['id'],
			'key' => $e['key'],
			'user' => $e['user']['id'],
			'status' => $e['status'],
			'createdAt' => $e['createdAt'],
			'returnedAt' => $e['returnedAt'],
		];

		if($e['status'] === MarketDevice::RETURNED) {
			$data['sequence'] = $e['sequence'];
		}

		if($e['returnedBy']->notEmpty()) {
			$data['returnedBy'] = $e['returnedBy']['id'];
		}

		if($e['closedAt'] !== NULL) {
			$data['closedAt'] = $e['closedAt'];
			$data['closedBy'] = $e['closedBy']->empty() ? NULL : $e['closedBy']['id'];
			$data['closedSequence'] = $e['closedSequence'];
			$data['closedPending'] = $e['closedPending'];
		}

		if($e['lostAt'] !== NULL) {
			$data['lostAt'] = $e['lostAt'];
			$data['lostBy'] = $e['lostBy']['id'];
		}

		return $data;

	}

	/**
	 * Rend les services de la structure dont la dernière signature ne se recalcule pas, par id. La chaîne elle-même
	 * se contrôle par \securing\SignatureControlLib::controlHmac(), source MARKET_DEVICE.
	 */
	public static function controlSignatures(\structure\Structure $eStructure): array {

		\structure\StructureLib::connectDatabase($eStructure);

		$cMarketDevice = MarketDevice::model()
			->select(MarketDevice::getSelection())
			->whereStructure($eStructure)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$anomalies = [];

		foreach($cMarketDevice as $eMarketDevice) {

			$anomaly = self::controlSignature($eStructure, \securing\Signature::MARKET_DEVICE, $eMarketDevice['id'], self::getSignatureData($eMarketDevice));

			if($anomaly !== NULL) {
				$anomalies[$eMarketDevice['id']] = $anomaly;
			}

		}

		return $anomalies;

	}

	/**
	 * Recalcule la dernière signature d'une référence sur la donnée d'aujourd'hui, comme
	 * SaleLib::controlSignatures() le fait pour une vente, et dit ce qui ne va pas, ou rien.
	 */
	public static function controlSignature(\structure\Structure $eStructure, string $source, int $reference, array $data): ?string {

		\structure\StructureLib::connectDatabase($eStructure);

		$eSignature = \securing\Signature::model()
			->select(\securing\Signature::getSelection())
			->whereSource($source)
			->whereReference($reference)
			->sort([
				'id' => SORT_DESC
			])
			->get();

		if($eSignature->empty()) {
			return 'no signature';
		}

		$eSignature['data'] = serialize($data);

		$hmac = \securing\SignatureLib::getHmac($eSignature);

		if($hmac !== $eSignature['hmac']) {
			return $hmac.' expected, '.$eSignature['hmac'].' found';
		}

		return NULL;

	}

	/**
	 * Verrouille la ligne de l'appareil jusqu'à la fin de la transaction ouverte par l'appelant, et rend ce qu'elle
	 * porte à cet instant : une lecture verrouillante rend la dernière ligne validée, là où l'appareil lu avant
	 * la transaction date d'avant l'attente, et un rendu de service a pu être validé entre-temps.
	 */
	public static function lock(MarketDevice $e): MarketDevice {

		return MarketDevice::model()
			->select(['status', 'sequence', 'chainHash'])
			->whereId($e)
			->getForUpdate();

	}

	/**
	 * Note une vente reçue, dans la transaction qui l'écrit (MarketLib::createFromMarket()), où le service et le
	 * marché ont été jugés sous leur verrou. Sur un service ouvert, l'appareil avance (advance()). Sur un service
	 * rendu, seul `lastSeenAt` s'écrit : la séquence est signée au rendu et ne bouge plus. Le service se juge sur la
	 * ligne verrouillée ici, pas sur celle de l'appelant, qui date d'avant l'attente.
	 *
	 * L'alerte AFTER_CLOSE n'est plus levée : une vente envoyée dans un marché fini est mise de côté. Celles qu'elle
	 * a levées avant le lot L2b restent lisibles.
	 *
	 * La vente en cours d'où sort la vente (`$draft`, que l'envoi désigne) quitte la liste partagée du poste dans la
	 * même transaction : l'appareil l'a effacée en scellant la vente, et son partage suivant, qui l'aurait retirée,
	 * peut attendre longtemps le réseau : elle se lirait d'ici là à la fois en cours et payée.
	 */
	public static function receive(MarketDevice $e, Sale $eSale, ?int $draft): void {

		$eSale->expects(['id', 'structure', 'marketSequence', 'marketChainHash']);
		$e->expects(['structure', 'market', 'pending']);

		MarketDevice::model()->beginTransaction();

			// Deux ventes du même appareil envoyées au même instant liraient sinon la même séquence attendue, et
			// l'une des deux ferait reculer la séquence de l'autre
			$eMarketDeviceLocked = self::lock($e);

			if($eMarketDeviceLocked->isOpen()) {
				self::advance($e, $eMarketDeviceLocked, $eSale['marketSequence'], $eSale['marketChainHash']);
			} else {
				self::see($e);
			}

			if($draft !== NULL) {
				MarketDeviceDraftLib::closeSold($e, $draft);
			}

		MarketDevice::model()->commit();

	}

	/**
	 * Avance la séquence, la chaîne et les ventes en attente d'un service ouvert sur l'envoi `$sequence` qu'il vient
	 * de faire, vente reçue ou envoi mis de côté, et pose une alerte quand l'envoi montre une vente manquante ou une
	 * chaîne rompue (décision du 2026-10-12, « détection et stockage de l'alerte côté serveur »).
	 * `$reasons` porte les alertes que l'appelant a déjà jugées.
	 *
	 * Un envoi plus ancien que le dernier reçu comble un trou déjà signalé : il ne fait reculer ni la séquence, ni
	 * la chaîne, ni les ventes en attente, et ne lève pas d'alerte de séquence.
	 *
	 * L'appelant tient le verrou de l'appareil, dont `$eMarketDeviceLocked` est la lecture. Il n'avance que sur un
	 * envoi dont le sceau a été vérifié : seul l'appareil qui tient le secret du service le fait avancer.
	 */
	public static function advance(MarketDevice $e, MarketDevice $eMarketDeviceLocked, int $sequence, ?string $chainHash, array $reasons = []): void {

		$e->expects(['structure', 'market', 'pending']);

		$sequenceExpected = $eMarketDeviceLocked['sequence'] + 1;

		$alerts = [];

		foreach($reasons as $reason) {
			$alerts[] = [$reason, NULL];
		}

		if($sequence > $sequenceExpected) {
			$alerts[] = [MarketDeviceAlert::SEQUENCE_GAP, NULL];
		} else if($sequence === $sequenceExpected) {

			$chainHashExpected = self::chain($eMarketDeviceLocked['chainHash'], $sequence);

			if($chainHash === NULL) {

				// Un appareil qui a chaîné ses ventes et cesse d'envoyer son maillon a rompu sa chaîne. Celui qui
				// n'en a jamais envoyé n'en tient pas : il n'y a rien à lui opposer
				if($eMarketDeviceLocked['chainHash'] !== NULL) {
					$alerts[] = [MarketDeviceAlert::CHAIN_BROKEN, $chainHashExpected];
				}

			} else if(
				// Un premier envoi se chaîne sur rien, les suivants sur le dernier maillon reçu
				($eMarketDeviceLocked['sequence'] === 0 or $eMarketDeviceLocked['chainHash'] !== NULL) and
				$chainHash !== $chainHashExpected
			) {
				$alerts[] = [MarketDeviceAlert::CHAIN_BROKEN, $chainHashExpected];
			}

		}

		// Un envoi ne lève chaque alerte qu'une fois, même reçu de nouveau
		$reasonsRaised = MarketDeviceAlert::model()
			->whereMarketDevice($e)
			->whereSequenceReceived($sequence)
			->getColumn('reason');

		foreach($alerts as [$reason, $chainHashAlert]) {

			if(in_array($reason, $reasonsRaised)) {
				continue;
			}

			MarketDeviceAlertLib::create(new MarketDeviceAlert([
				'structure' => $e['structure'],
				'market' => $e['market'],
				'marketDevice' => $e,
				'reason' => $reason,
				'sequenceExpected' => $sequenceExpected,
				'sequenceReceived' => $sequence,
				'chainHashExpected' => $chainHashAlert,
			]));

		}

		$properties = ['lastSeenAt'];
		$e['lastSeenAt'] = MarketDevice::model()->now();

		if($sequence >= $sequenceExpected) {
			$properties[] = 'sequence';
			$properties[] = 'pending';
			$e['sequence'] = $sequence;

			// Le dernier maillon reçu reste celui auquel l'envoi suivant sera comparé : un envoi sans maillon ne
			// l'efface pas, sans quoi il éteindrait la comparaison pour tous les suivants
			if($chainHash !== NULL) {
				$properties[] = 'chainHash';
				$e['chainHash'] = $chainHash;
			}

		}

		MarketDevice::model()
			->select($properties)
			->update($e);

	}

	/** Note qu'un service rendu a encore parlé, sans rien toucher de ce que son rendu a signé. */
	public static function see(MarketDevice $e): void {

		$e['lastSeenAt'] = MarketDevice::model()->now();

		MarketDevice::model()
			->select(['lastSeenAt'])
			->update($e);

	}

	/**
	 * Le renvoi d'un numéro déjà reçu est le renvoi de la même vente quand il porte le même sceau, et l'appelant
	 * rend alors la vente reçue. Un sceau différent, vérifié sous le secret du service, dit que deux ventes portent
	 * le même numéro sur l'appareil (stockage local cloné, compteur reparti en arrière) : la seconde ne sera jamais
	 * créée, l'alerte le dit au gérant avec le maillon de la vente gardée, et l'appelant met la seconde de côté.
	 */
	public static function replay(MarketDevice $e, Sale $eSale, string $seal): bool {

		$e->expects(['sequence']);
		$eSale->expects(['structure', 'marketSequence', 'marketChainHash', 'marketSeal', 'marketParent']);

		if(
			$eSale['marketSeal'] !== NULL and
			hash_equals($eSale['marketSeal'], $seal)
		) {
			return TRUE;
		}

		MarketDeviceAlertLib::create(new MarketDeviceAlert([
			'structure' => $eSale['structure'],
			'market' => $eSale['marketParent'],
			'marketDevice' => $e,
			'reason' => MarketDeviceAlert::SEQUENCE_REUSED,
			'sequenceExpected' => $e['sequence'] + 1,
			'sequenceReceived' => $eSale['marketSequence'],
			'chainHashExpected' => $eSale['marketChainHash'],
		]));

		return FALSE;

	}

	/**
	 * Le poste de caisse dit avoir imprimé le ticket d'une vente annulée, qui n'en a pas : l'acte reste refusé, et
	 * l'alerte le dit au gérant. L'acte se renvoie tant que l'appareil ne l'a pas vu reçu, l'alerte ne se lève donc
	 * qu'une fois par numéro. Le numéro est celui de l'envoi, que la vente reprise d'une mise de côté ne porte pas.
	 */
	public static function alertTicketCanceled(Sale $eSale, int $sequence): void {

		$eSale->expects(['structure', 'marketParent', 'marketDevice']);

		$raised = MarketDeviceAlert::model()
			->whereMarketDevice($eSale['marketDevice'])
			->whereSequenceReceived($sequence)
			->whereReason(MarketDeviceAlert::TICKET_CANCELED)
			->exists();

		if($raised) {
			return;
		}

		MarketDeviceAlertLib::create(new MarketDeviceAlert([
			'structure' => $eSale['structure'],
			'market' => $eSale['marketParent'],
			'marketDevice' => $eSale['marketDevice'],
			'reason' => MarketDeviceAlert::TICKET_CANCELED,
			'sequenceExpected' => $sequence,
			'sequenceReceived' => $sequence,
			'chainHashExpected' => NULL,
		]));

	}


	/**
	 * Les dossiers statiques dont la caisse pose un fichier, par package (MarketDeviceUi::addMarket(), le gabarit et
	 * la planche d'icônes), et ceux de la barre de la dev : en dev, la version de la caisse suit leurs fichiers.
	 */
	const VERSION_DIRECTORIES = [
		'dev' => ['css', 'js'],
		'util' => ['css', 'js', 'fonts', 'lib'],
		'main' => ['css', 'js', 'fonts'],
		'media' => ['css', 'js'],
		'payment' => ['css', 'js'],
		'product' => ['css', 'js'],
		'selling' => ['css', 'js'],
		'sequence' => ['css'],
	];

	// La dev réécrit `conf.js` à chaque requête (`media\LimeObserverLib`), d'un contenu qui ne vient que du code : il
	// changerait la version à chaque chargement, et aucun instantané ne se rouvrirait
	const VERSION_SKIPPED = [
		'media' => ['js/conf.js'],
	];

	/**
	 * La coquille de la caisse et le script de son service worker servent à tous les comptes de l'appareil, qui les
	 * demande sans cookie : ils ne lisent pas de session, et leur réponse ne doit pas en ouvrir une.
	 */
	public static function isWithoutSession(string $page): bool {
		return in_array($page, ['caisse/coquille', 'caisse/service-worker.js'], TRUE);
	}

	/**
	 * La version de la caisse, seule lue par le script du service worker, l'adresse de la coquille et l'instantané
	 * de la page : un instantané ne se rouvre que dans la coquille de sa version. En dev, la version des assets
	 * change à chaque chargement complet, et un instantané ne serait jamais rouvrable : elle suit alors la dernière
	 * modification des fichiers statiques que la caisse charge.
	 */
	public static function getVersion(): string {

		if(LIME_ENV !== ENV_DEV) {
			return \Asset::getVersion();
		}

		$modifiedAt = 0;

		foreach(self::VERSION_DIRECTORIES as $package => $types) {

			foreach($types as $type) {

				$static = \Package::getPath($package).'/static/';
				$directory = $static.$type;

				if(is_dir($directory) === FALSE) {
					continue;
				}

				$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));

				foreach($files as $file) {

					if(in_array(substr($file->getPathname(), strlen($static)), self::VERSION_SKIPPED[$package] ?? [], TRUE)) {
						continue;
					}

					$modifiedAt = max($modifiedAt, $file->getMTime());

				}

			}

		}

		return (string)$modifiedAt;

	}

	/**
	 * La politique de la page de caisse et de sa coquille, tranchée le 21/10. Le cadriciel évalue du code
	 * (`onrender`, `data-ajax-class`, réponses ajax) et la page porte des scripts et des gestionnaires en ligne, d'où
	 * `unsafe-inline` et `unsafe-eval` ; ce qu'elle garde, c'est qu'aucune requête ne sort vers un autre hôte et
	 * qu'aucune autre page n'encadre la caisse.
	 */
	public static function getPolicy(): string {

		return implode('; ', [
			"default-src 'self'",
			"script-src 'self' 'unsafe-inline' 'unsafe-eval'",
			"style-src 'self' 'unsafe-inline'",
			"img-src 'self' data: ".\media\MediaSetting::getUrl(),
			"font-src 'self'",
			"connect-src 'self'",
			"worker-src 'self'",
			"object-src 'none'",
			"base-uri 'self'",
			"form-action 'self'",
			"frame-ancestors 'none'",
		]);

	}

	/**
	 * Vrai si le script du service worker demandé pour la version `$requested` peut être servi. Une version qui n'est
	 * plus celle du serveur se refuse, comme la coquille : son installation échoue alors, tout ou rien, et le service
	 * worker déjà en place garde la coquille qui rouvre l'écran gardé, au lieu qu'une version plus récente, installée
	 * sous l'adresse d'une autre, l'efface. Sans version, c'est une inscription d'avant les adresses versionnées, et
	 * le script courant la remet à jour ; hors drapeau, le script de fin doit atteindre toutes les inscriptions.
	 */
	public static function isWorkerServed(?string $requested, bool $active = SellingSetting::IS_MARKET_DEVICE_ACTIVE): bool {

		if(
			$requested === NULL or
			$active === FALSE
		) {
			return TRUE;
		}

		return ($requested === self::getVersion());

	}

	/**
	 * Le script du service worker de la caisse. Hors drapeau, il ne fait que se désinscrire, pour qu'aucun appareil
	 * ne garde une caisse que plus rien ne charge. L'interrupteur de coupure n'est ajouté qu'en dev : ses octets ne
	 * sont jamais servis ailleurs.
	 */
	public static function getWorker(string $environment, bool $active = SellingSetting::IS_MARKET_DEVICE_ACTIVE): string {

		$directory = \Package::getPath('selling').'/static/js/';

		if($active === FALSE) {
			return file_get_contents($directory.'marketDeviceWorkerEnd.js');
		}

		$version = self::getVersion();

		$script = file_get_contents($directory.'marketDeviceStore.js')."\n";
		$script .= file_get_contents($directory.'marketDeviceQueue.js')."\n";
		$script .= file_get_contents($directory.'marketDeviceWorker.js')."\n";

		if($environment === ENV_DEV) {
			$script .= file_get_contents($directory.'marketDeviceWorkerDev.js')."\n";
			$script .= 'SellingMarketDeviceWorkerDev.start();'."\n";
		}

		$script .= 'SellingMarketDeviceWorker.start('.json_encode($version).', '.json_encode(MarketDeviceUi::urlShell($version)).');'."\n";

		return $script;

	}

}
?>
