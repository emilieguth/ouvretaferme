<?php
namespace amap;

/**
 * La feuille de distribution, à l'écran et en PDF.
 *
 * Deux portes l'ouvrent, et la feuille sait laquelle par `$eProducer` : vide, c'est le bureau, qui
 * voit tous les producteurs de la date ; posé, c'est le producteur, qui ne voit que ses rangs. Les
 * gestes que l'écran propose arrivent de la page (`$gestures`), décidés par les mêmes droits que les
 * actions qui les reçoivent.
 */
class SheetUi {

	public function __construct() {

		\Asset::css('amap', 'sheet.css');

	}

	public static function url(Distribution $eDistribution, Producer $eProducer = new Producer()): string {

		if($eProducer->empty()) {
			return '/ferme/'.$eDistribution['amap']['id'].'/distributions/'.$eDistribution['id'].'/feuille';
		}

		return '/ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'].'/distributions/'.$eDistribution['id'].'/feuille';

	}

	/**
	 * Le document de la feuille. `$eProducerSelected` borne celui du bureau à un producteur de la date,
	 * sous un autre nom que `producer`, qui dit sur l'adresse que la feuille est celle du producteur.
	 */
	public static function urlPdf(Distribution $eDistribution, Producer $eProducer = new Producer(), Producer $eProducerSelected = new Producer()): string {

		if($eProducer->empty()) {
			return '/amap/sheet:pdf?id='.$eDistribution['amap']['id'].'&distribution='.$eDistribution['id'].($eProducerSelected->empty() ? '' : '&producerSelected='.$eProducerSelected['id']);
		}

		return '/amap/sheet:pdf?id='.$eProducer['producer']['id'].'&producer='.$eProducer['id'].'&distribution='.$eDistribution['id'];

	}

	/** La feuille d'émargement du bureau, qui réunit les adhérents de tous les producteurs de la date. */
	public static function urlPdfSigning(Distribution $eDistribution): string {
		return '/amap/sheet:pdf?id='.$eDistribution['amap']['id'].'&distribution='.$eDistribution['id'].'&signing=1';
	}

	public static function getPdfFilename(Distribution $eDistribution, Producer $eProducerSelected = new Producer(), bool $signing = FALSE): string {

		$date = $eDistribution['shopDate']['deliveryDate'];

		if($signing) {
			return s("emargement-{value}", $date).'.pdf';
		}

		if($eProducerSelected->empty()) {
			return s("feuille-{value}", $date).'.pdf';
		}

		return s("feuille-{date}-{producer}", ['date' => $date, 'producer' => toFqn($eProducerSelected['producer']['name'])]).'.pdf';

	}

	public static function getRowId(Subscription $eSubscription): string {
		return 'amap-sheet-row-'.$eSubscription['id'];
	}

	/**
	 * La tête de la feuille : la date, et son état quand elle est annulée chez le producteur, dont la
	 * feuille n'a pas le bloc de `getCanceled()` ; au bureau ce bloc le dit, et un badge le dirait
	 * deux fois. Chez le producteur, le collectif, puis le lieu et son créneau, puisqu'il
	 * livre peut-être plusieurs AMAP le même jour ; chez le collectif, le lieu et son créneau ouvrent
	 * la feuille (`getRecord()`), comme sur toute fiche d'un groupe. Une feuille de plusieurs points
	 * nomme chacun en tête de sa section (`getSection()`), et sa tête n'en nomme aucun. Le retour mène
	 * à l'écran d'où la porte s'ouvre.
	 */
	public function getHeader(Distribution $eDistribution, Producer $eProducer, \Collection $cProducerServing, int $level = 1, bool $help = FALSE): string {

		$context = [];

		if($eProducer->notEmpty()) {

			$context[] = encode($eProducer['amap']['name']);

			if($eDistribution['cPointSheet']->count() === 1) {
				$context = array_merge($context, self::getPointContext($eDistribution, $eDistribution['cPointSheet']->first()));
			}

		}

		return \main\DesignUi::getPageHeader(
			title: DistributionUi::getDistributionTitle($eDistribution),
			context: implode(' · ', $context),
			state: ($eDistribution['status'] === Distribution::CANCELED and $eProducer->notEmpty()) ? ' '.DistributionUi::getCanceledBadge() : '',
			back: $eProducer->empty() ? '/ferme/'.$eDistribution['amap']['id'].'/distributions' : ListUi::urlAmap($eProducer['producer'], $eProducer),
			tools: self::getPrint($eDistribution, $eProducer, $cProducerServing).HelpUi::getButton($eProducer->empty() ? 'sheet' : 'sheet-producer', $help),
			settings: $eProducer->empty() ? self::getGear($eDistribution) : '',
			backLabel: $eProducer->empty() ? s("Distributions") : '',
			level: $level
		);

	}

	/**
	 * « Imprimer la feuille ». Le producteur n'imprime que la sienne. Le bureau choisit entre la feuille
	 * entière, en tête parce que c'est le geste qu'il connait, la feuille d'émargement, et, quand
	 * plusieurs producteurs servent ce jour-là, la feuille d'un seul, qu'il remet à sa table.
	 * `$cProducerServing` arrive de la page, vide chez le producteur.
	 */
	protected static function getPrint(Distribution $eDistribution, Producer $eProducer, \Collection $cProducerServing): string {

		$label = \main\DesignUi::getGestureLabel('file-pdf', s("Imprimer la feuille"));

		if($eProducer->notEmpty()) {
			return '<a href="'.self::urlPdf($eDistribution, $eProducer).'" data-ajax-download data-waiter class="btn btn-outline-secondary">'.$label.'</a>';
		}

		$h = '<a data-dropdown="bottom-end" class="btn btn-outline-secondary dropdown-toggle">'.$label.'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<a href="'.self::urlPdf($eDistribution).'" data-ajax-download data-waiter class="dropdown-item">'.s("Toute la feuille").'</a>';
			$h .= '<a href="'.self::urlPdfSigning($eDistribution).'" data-ajax-download data-waiter class="dropdown-item">'.s("Feuille d'émargement").'</a>';
			if($cProducerServing->count() > 1) {
				foreach($cProducerServing as $eProducerServing) {
					$h .= '<a href="'.self::urlPdf($eDistribution, eProducerSelected: $eProducerServing).'" data-ajax-download data-waiter class="dropdown-item">'.encode($eProducerServing['producer']['name']).'</a>';
				}
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * La roue du bureau, qui ouvre le panneau de la date et l'annule comme ses disques sur la page des
	 * distributions (`DistributionUi::getRecordDiscs()`), sous les mêmes gardes : un jour du calendrier mène
	 * ici, et la date se règle sans y retourner. Le producteur n'en a pas, régler une date étant le
	 * geste du bureau (`Distribution::canWrite()`).
	 */
	protected static function getGear(Distribution $eDistribution): string {

		$items = '';

		if($eDistribution->assertUpdate()) {
			$items .= '<a href="'.DistributionUi::urlUpdate($eDistribution).'" class="dropdown-item">'.s("Modifier la distribution").'</a>';
		}

		if($eDistribution->assertCancel() and $eDistribution->acceptContractsOpen()) {
			$items .= DistributionUi::getCancelLink($eDistribution, s("Annuler la distribution"), 'dropdown-item');
		}

		if($items === '') {
			return '';
		}

		return \main\DesignUi::getGear($items);

	}

	/**
	 * Sous la tête de la feuille du bureau d'une date annulée, son état et « Rétablir », le bloc du
	 * panneau de la date, sous les gardes de sa roue sur la page des distributions. Le badge de la tête
	 * suffit au producteur, qui ne rétablit pas une date.
	 */
	public function getCanceled(Distribution $eDistribution, Producer $eProducer): string {

		if($eProducer->notEmpty() or $eDistribution['status'] !== Distribution::CANCELED) {
			return '';
		}

		return DistributionUi::getCanceledBlock($eDistribution, ($eDistribution->assertRestore() and $eDistribution->acceptContractsOpen()));

	}

	/**
	 * Le lieu de la feuille d'un seul point et son créneau, en tête de la feuille du collectif. Le
	 * créneau, celui que la distribution pose ou à défaut celui du point, se tait quand aucun des deux
	 * n'en porte.
	 */
	protected function getRecord(Distribution $eDistribution, \shop\Point $ePoint): string {

		$slot = DistributionUi::getPointSlotValue($eDistribution, $ePoint);

		$items = \main\DesignUi::getRecordItem(s("Point de retrait"), DistributionUi::getPointLine($ePoint), class: 'util-record-item-wide');
		if($slot !== NULL) {
			$items .= \main\DesignUi::getRecordItem(s("Créneau"), mb_ucfirst($slot));
		}

		return \main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', class: 'mb-2');

	}

	/** Le lieu d'une section et son créneau, celui que la distribution pose ou à défaut le sien. */
	protected static function getPointContext(Distribution $eDistribution, \shop\Point $ePoint): array {

		return array_filter([
			DistributionUi::getPointLine($ePoint),
			DistributionUi::getPointSlotValue($eDistribution, $ePoint)
		]);

	}

	/**
	 * La feuille rangée par point de retrait (`SheetLib::fillPointsSheet()`), puisque c'est à un point
	 * que se tient chaque feuille : une section par point, chacune avec ses postes de permanence. Une
	 * date d'un seul point n'a qu'une section, que nomment déjà la tête chez le producteur et la fiche
	 * en haut de la feuille chez le collectif, et ses postes en tête.
	 *
	 * @param array{collect: bool, credit: bool, pay: bool} $gestures
	 */
	public function get(Distribution $eDistribution, \Collection $cProducer, Producer $eProducer, array $gestures): string {

		$cPointSheet = $eDistribution['cPointSheet'];

		if($cPointSheet->count() === 1) {

			$ePoint = $cPointSheet->first();

			$h = $eProducer->empty() ? $this->getRecord($eDistribution, $ePoint) : '';

			$h .= $this->getFigures($this->getDuties($ePoint['cDuty'], $eProducer->notEmpty()).$this->getBaskets($ePoint));

			return $h.$this->getSectionBody($eDistribution, $ePoint, $cProducer, $eProducer->notEmpty(), $gestures, TRUE);

		}

		$h = '';

		foreach($cPointSheet as $ePoint) {
			$h .= $this->getSection($eDistribution, $ePoint, $cProducer, $eProducer->notEmpty(), $gestures);
		}

		return $h;

	}

	/** La section d'un point, quand la date en a plusieurs : son nom et son créneau, ses postes, puis ses paniers. */
	protected function getSection(Distribution $eDistribution, \shop\Point $ePoint, \Collection $cProducer, bool $forProducer, array $gestures): string {

		$slot = DistributionUi::getPointSlotValue($eDistribution, $ePoint);

		$h = '<section class="amap-sheet-point">';

			$h .= '<h2>'.encode($ePoint['name']).'</h2>';

			if($slot !== NULL) {
				$h .= '<p class="color-muted">'.mb_ucfirst($slot).'</p>';
			}

			$duties = $this->getDuties($ePoint['cDuty'], $forProducer);

			// Un point où personne ne retire rien se dit en une ligne, et non par un bloc vide par producteur.
			if($ePoint['subscriptions'] === 0 and $ePoint['cSubscriptionDistributionAbsent']->empty()) {
				$h .= $this->getFigures($duties);
				$h .= '<div class="util-empty mb-2">'.s("Personne ne retire de produits à ce point de retrait ce jour-là.").'</div>';
			} else {
				$h .= $this->getFigures($duties.$this->getBaskets($ePoint));
				// Une date de plusieurs points sert ailleurs ceux qu'un point ne sert pas.
				$h .= $this->getSectionBody($eDistribution, $ePoint, $cProducer, $forProducer, $gestures, FALSE);
			}

		$h .= '</section>';

		return $h;

	}

	/**
	 * Les blocs des producteurs qui servent quelqu'un, puis ceux qui ne servent personne, nommés ensemble
	 * en une ligne : un bloc titré qui dit qu'il est vide prend à l'écran la place d'un bloc à servir, et
	 * le permanencier cherche ceux-là. Le producteur, qui ne voit que le sien, garde la phrase de son
	 * bloc vide.
	 *
	 * `$singlePoint` dit que la date n'a qu'un point de retrait : les phrases parlent alors du jour, le
	 * point n'ayant pas à être distingué d'un autre.
	 */
	protected function getSectionBody(Distribution $eDistribution, \shop\Point $ePoint, \Collection $cProducer, bool $forProducer, array $gestures, bool $singlePoint): string {

		if($cProducer->empty()) {
			return '<div class="util-empty">'.s("Aucun producteur ne livre cette distribution.").'</div>';
		}

		$h = '';
		$idle = [];

		foreach($cProducer as $producerId => $eProducerBlock) {

			$cSubscription = $ePoint['ccSubscription'][$producerId];

			if($cSubscription->empty() and $forProducer === FALSE) {
				$idle[] = encode($eProducerBlock['producer']['name']);
			} else {
				$h .= $this->getBlock($eDistribution, $eProducerBlock, $cSubscription, $forProducer, $gestures, $singlePoint);
			}

		}

		if($idle !== []) {
			$values = ['producers' => SubscriptionPaymentUi::getList($idle)];
			$h .= '<p class="color-muted">'.($singlePoint ? s("Personne à servir ce jour-là chez {producers}.", $values) : s("Personne à servir à ce point de retrait chez {producers}.", $values)).'</p>';
		}

		$h .= $this->getAbsents($ePoint, $forProducer);

		return $h;

	}

	protected function getFigures(string $figures): string {

		if($figures === '') {
			return '';
		}

		return '<div class="util-deck-figures mb-2">'.$figures.'</div>';

	}

	/**
	 * Les postes d'un point et qui les tient. Le producteur ne les voit pas : ce sont ceux du
	 * collectif, et il n'y a rien à faire.
	 */
	protected function getDuties(\Collection $cDuty, bool $forProducer): string {

		if($forProducer) {
			return '';
		}

		$figures = '';

		foreach($cDuty as $eDuty) {
			$figures .= \main\DesignUi::getDeckFigure(encode($eDuty['name']), DutyUi::getDeckRowVolunteers($eDuty));
		}

		return $figures;

	}

	/** Les paniers à remettre au point, un compte par produit. Le producteur ne voit que les siens. */
	protected function getBaskets(\shop\Point $ePoint): string {

		if($ePoint['baskets'] === []) {
			return '';
		}

		$baskets = [];

		foreach($ePoint['baskets'] as ['name' => $name, 'number' => $number]) {
			$baskets[] = \util\TextUi::number($number, NULL).' '.encode($name);
		}

		return \main\DesignUi::getDeckFigure(s("Produits"), implode(' · ', $baskets));

	}

	/**
	 * Une ligne de contenu, nommée par sa formule, et par son contrat quand un autre contrat du même
	 * producteur livre le même produit ce jour (`sharedProduct`) : sans lui, les deux lignes
	 * porteraient le même nom. Une formule composée lit sa composition, avec ses quantités même cachée
	 * aux adhérents, sinon le texte écrit pour la date, sinon « contenu à annoncer ».
	 */
	protected static function getContentLine(ContractProduct $eContractProduct): string {

		$name = encode($eContractProduct['product']['name']);

		if($eContractProduct['sharedProduct']) {
			$name .= ' · '.encode($eContractProduct['contract']['name']);
		}

		if($eContractProduct['product']['cItemIngredient']->notEmpty()) {
			$content = encode(ContractProductUi::getCompositionText($eContractProduct['product']['cItemIngredient']));
		} else if($eContractProduct['eDistributionContent']->notEmpty()) {
			$content = \util\TextUi::multiline($eContractProduct['eDistributionContent']['content']);
		} else {
			$content = s("contenu à annoncer");
		}

		return '<b>'.$name.'</b> '.$content;

	}

	/**
	 * Le bloc d'un producteur. Le bureau le voit sous le nom du producteur, le producteur sous aucun nom :
	 * c'est le sien. La troisième colonne prend le nom du règlement des rangs quand ils l'ont tous en
	 * commun, sinon un nom qui les couvre.
	 */
	protected function getBlock(Distribution $eDistribution, Producer $eProducer, \Collection $cSubscription, bool $forProducer, array $gestures, bool $singlePoint): string {

		$h = '';

		if($forProducer === FALSE) {
			$h .= '<h3>'.encode($eProducer['producer']['name']).' '.\main\DesignUi::getCounter($cSubscription->count()).'</h3>';
		}

		if($cSubscription->empty()) {
			return $h.\main\DesignUi::getBlockEmpty($singlePoint ? s("Aucun adhérent à servir ce jour-là") : s("Aucun adhérent à servir à ce point de retrait"));
		}

		// Le contenu de chaque formule, à lire en remettant les paniers.
		if($eProducer['cContractProductContent']->notEmpty()) {
			$h .= '<p class="color-muted">'.implode('<br/>', $eProducer['cContractProductContent']->makeArray(fn(ContractProduct $eContractProduct) => self::getContentLine($eContractProduct))).'</p>';
		}

		$payment = match($eProducer['paymentModes']) {
			[Contract::WALLET] => s("Cagnotte"),
			[Contract::SALE] => s("Réglé ce jour"),
			default => s("Règlement")
		};

		$h .= '<div class="util-table util-table-even util-table-middle amap-sheet util-table-stack util-list-cards mb-2">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Adhérent").'</div>';
				$h .= '<div>'.s("Produits").'</div>';
				$h .= '<div>'.$payment.'</div>';
				$h .= '<div>'.s("Émargé").'</div>';
			$h .= '</div>';

			foreach($cSubscription as $eSubscription) {
				$h .= self::getRow($eDistribution, $eProducer, $eSubscription, $forProducer, $gestures);
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Qui retire le panier ce jour-là (`SheetLib::fillPickup()`) : un nom, ou les deux pour « l'un ou
	 * l'autre ».
	 */
	protected static function getPickup(Subscription $eSubscription): string {

		$names = $eSubscription['cCustomerPickup']->makeArray(fn(\selling\Customer $eCustomer) => encode($eCustomer->getName()));

		return match(count($names)) {
			1 => $names[0],
			2 => s("{first} ou {second}", ['first' => $names[0], 'second' => $names[1]])
		};

	}

	/** La date manquée dont le panier arrive ce jour-là, avancé ou reporté (`SheetLib::fillProducer()`). */
	protected static function getPostponedFrom(Distribution $eDistributionPostponed): string {

		$origin = lcfirst(DistributionUi::getDistributionTitle($eDistributionPostponed));

		return $eDistributionPostponed['advanced'] ? s("Avancé du {value}", $origin) : s("Reporté du {value}", $origin);

	}

	/**
	 * Le titulaire, quand son second adhérent retire seul le panier : la feuille le cherche aussi sous
	 * ce nom, celui de la cagnotte et des règlements.
	 */
	protected static function getPickupHolder(Subscription $eSubscription, string $tag, string $class): string {

		if($eSubscription['eCustomerHolder']->empty()) {
			return '';
		}

		return '<'.$tag.' class="'.$class.'">'.s("Souscription de {value}", encode($eSubscription['eCustomerHolder']->getName())).'</'.$tag.'>';

	}

	/**
	 * Le rang d'une souscription, rendu par la page comme par la réponse d'un geste, qui le remplace.
	 */
	public static function getRow(Distribution $eDistribution, Producer $eProducer, Subscription $eSubscription, bool $forProducer, array $gestures): string {

		$h = '<div class="util-table-row" id="'.self::getRowId($eSubscription).'">';

			$h .= '<div>';
				$h .= '<b>'.self::getPickup($eSubscription).'</b>';
				$h .= self::getPickupHolder($eSubscription, 'div', 'util-annotation');
				foreach($eSubscription['cDistributionPostponed'] as $eDistributionPostponed) {
					$h .= '<div class="util-annotation">'.self::getPostponedFrom($eDistributionPostponed).'</div>';
				}
			$h .= '</div>';

			$h .= '<div>';
				foreach($eSubscription['cSubscriptionLine'] as $eSubscriptionLine) {
					$h .= '<div>'.s("{product}&nbsp;×&nbsp;{number}", ['product' => encode($eSubscriptionLine['product']['name']), 'number' => \util\TextUi::number($eSubscriptionLine['numberDistribution'], NULL)]).'</div>';
				}
			$h .= '</div>';

			$h .= '<div class="'.self::getPaymentClass($eSubscription).'" data-label="'.self::getPaymentLabel($eSubscription).'">'.self::getPayment($eDistribution, $eProducer, $eSubscription, $forProducer, $gestures).'</div>';

			$h .= '<div class="util-table-stack-action amap-sheet-collect" data-label="'.s("Émargé").'">'.self::getCollect($eDistribution, $eProducer, $eSubscription, $forProducer, $gestures['collect']).'</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que tout geste de la feuille envoie, pour que l'action relise le même rang que l'écran : en
	 * attributs d'un lien (`getPost()`), en adresse du panneau de « Créditer », ou en champs cachés de
	 * son formulaire (`WalletUi::credit()`).
	 */
	public static function getRowInput(Distribution $eDistribution, Producer $eProducer, Subscription $eSubscription, bool $forProducer): array {

		return [
			'id' => $forProducer ? $eProducer['producer']['id'] : $eDistribution['amap']['id'],
			'origin' => $forProducer ? 'producer' : 'amap',
			'producer' => $eProducer['id'],
			'distribution' => $eDistribution['id'],
			'subscription' => $eSubscription['id']
		];

	}

	protected static function getPost(Distribution $eDistribution, Producer $eProducer, Subscription $eSubscription, bool $forProducer): array {

		$post = [];

		foreach(self::getRowInput($eDistribution, $eProducer, $eSubscription, $forProducer) as $name => $value) {
			$post['post-'.$name] = $value;
		}

		return $post;

	}

	/** Le solde d'une cagnotte se range à côté de son geste. Le contenu d'une vente s'empile, et une rangée le mettrait côte à côte. */
	protected static function getPaymentClass(Subscription $eSubscription): string {

		return match($eSubscription['paymentMode']) {
			Contract::WALLET => 'amap-sheet-payment',
			Contract::SALE, Contract::INVOICE, Contract::SCHEDULE => ''
		};

	}

	protected static function getPaymentLabel(Subscription $eSubscription): string {

		return match($eSubscription['paymentMode']) {
			Contract::WALLET => s("Cagnotte"),
			Contract::SALE, Contract::INVOICE, Contract::SCHEDULE => s("Règlement")
		};

	}

	protected static function getPayment(Distribution $eDistribution, Producer $eProducer, Subscription $eSubscription, bool $forProducer, array $gestures): string {

		return match($eSubscription['paymentMode']) {
			Contract::WALLET => self::getWallet($eDistribution, $eProducer, $eSubscription, $forProducer, $gestures['credit']),
			Contract::SALE => self::getSales($eDistribution, $eProducer, $eSubscription, $forProducer, $gestures['pay']),
			Contract::INVOICE, Contract::SCHEDULE => '<span class="color-muted">'.mb_ucfirst(ContractUi::p('paymentMode')->values[$eSubscription['paymentMode']]).'</span>'
		};

	}

	/**
	 * Le solde de la cagnotte, et ce qui lui manque pour régler le panier du jour avec tout ce qui le
	 * précède (`SheetLib::fillWallets()`), à recueillir à la distribution. « Créditer » ouvre le
	 * panneau du crédit d'un chèque, que la feuille referme en redessinant les rangs de la fiche.
	 */
	protected static function getWallet(Distribution $eDistribution, Producer $eProducer, Subscription $eSubscription, bool $forProducer, bool $credit): string {

		$eCustomer = $eSubscription['eCustomerWallet'];

		$h = '<div class="amap-sheet-payment-value">';

			if($eCustomer['missingAt'] > 0.0) {
				$h .= '<span class="badge badge-warning">'.s("{value} à recharger", \util\TextUi::money($eCustomer['missingAt'])).'</span>';
				$h .= '<div class="util-annotation">'.s("Solde {value}", \util\TextUi::money($eCustomer['balance'])).'</div>';
			} else {
				$h .= \util\TextUi::money($eCustomer['balance']);
			}

		$h .= '</div>';

		if(
			$credit and
			$eProducer->assertCredit()
		) {
			$h .= '<div><a href="/amap/sheet:credit?'.http_build_query(self::getRowInput($eDistribution, $eProducer, $eSubscription, $forProducer)).'" class="btn btn-sm btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Créditer").'</a></div>';
		}

		return $h;

	}

	/** Ce que le document imprimé dit d'une cagnotte : qu'elle est à recharger, sans montant. */
	protected static function getPdfWallet(Subscription $eSubscription): string {

		if($eSubscription['eCustomerWallet']['missingAt'] > 0.0) {
			return '<span class="badge badge-warning">'.s("À recharger").'</span>';
		} else {
			return '';
		}

	}

	/**
	 * La vente du jour, ce qui reste dû des distributions passées, et « Encaisser », qui pointe tout cela
	 * par le moyen choisi. Une vente du jour réglée dit son moyen, réglée en partie son reste, et une
	 * vente qui ne sera pas payée la pastille de cet état (`PaymentTransactionUi::getPaymentStatusBadge()`) ;
	 * une vente qui n'est pas encore créée le dit sous le montant qu'elle vaudra, celui d'un panier de
	 * saison (`SheetLib::getAmountExpected()`), et seule pour une commande par date. Une vente du jour
	 * expirée dit son état, que le producteur lève en la confirmant de nouveau. Une vente du rang
	 * qu'un envoi attend au TPE ferme « Encaisser », que l'action refuserait, et le rang le dit à sa place.
	 */
	protected static function getSales(Distribution $eDistribution, Producer $eProducer, Subscription $eSubscription, bool $forProducer, bool $pay): string {

		$eSale = $eSubscription['eSale'];

		if($eSale->empty()) {
			$h = ($eSubscription['amountExpected'] === NULL) ?
				'<span class="color-muted">'.($forProducer ? s("Vente pas encore créée") : s("Montant pas encore connu")).'</span>' :
				\util\TextUi::money($eSubscription['amountExpected']).'<div class="util-annotation">'.s("Vente pas encore créée").'</div>';
		} else {
			$h = \util\TextUi::money($eSale['priceIncludingVat']);
		}

		if($eSale->notEmpty() and $eSale['preparationStatus'] === \selling\Sale::EXPIRED) {
			$h .= '<div>'.\selling\SaleUi::getStatusBadge($eSale).'</div>';
		}

		foreach($eSubscription['cSaleForgotten'] as $eSaleForgotten) {
			$h .= ' <span class="badge badge-warning">'.s("+ {amount} du {date}", ['amount' => \util\TextUi::money($eSaleForgotten['owed']), 'date' => \util\DateUi::numeric($eSaleForgotten['shopDate']['deliveryDate'], \util\DateUi::DAY_MONTH)]).'</span>';
		}

		// Un avoir remboursé en partie n'a pas de reste à régler (`SaleLib::isOwed()`).
		if($eSale->notEmpty() and $eSale['isOwed'] and $eSale['paymentStatus'] === \selling\Sale::PARTIAL_PAID) {
			$h .= '<div><span class="badge badge-neutral">'.s("Réglé en partie, reste {value}", \util\TextUi::money($eSale['owed'])).'</span></div>';
		}

		// Un avoir du jour n'a rien à régler (`salePaid`), mais rien n'y a été réglé non plus.
		if($eSubscription['salePaid'] and $eSale->isCreditNote() === FALSE) {
			// Une vente soldée après un règlement partiel porte deux règlements, souvent du même moyen : chacun ne se nomme qu'une fois.
			$methods = array_unique($eSale['cPaymentPaid']->makeArray(fn(\payment\Payment $ePayment) => \payment\MethodUi::getNameInSentence($ePayment['method'])));
			$h .= '<div class="font-sm color-success">'.\Asset::icon('check-lg').' '.($methods === [] ? s("réglé") : s("réglé, {value}", implode(', ', $methods))).'</div>';
		} else if(
			$eSale->notEmpty() and
			$eSale->isCreditNote() === FALSE and
			$eSale['paymentStatus'] === \selling\Sale::NEVER_PAID
		) {
			$h .= '<div>'.\payment\PaymentTransactionUi::getPaymentStatusBadge($eSale).'</div>';
		}

		if($eSubscription['cSaleSent']->notEmpty()) {

			$h .= '<div class="font-sm color-todo">'.\Asset::icon('hourglass-split').' '.p("Un paiement en cours sur le TPE", "{value} paiements en cours sur le TPE", $eSubscription['cSaleSent']->count()).'</div>';

		} else if(
			$pay and
			$eSubscription['cSalePayable']->notEmpty() and
			$eSubscription['cMethod']->notEmpty()
		) {

			$h .= '<div>';
				$h .= '<a data-dropdown="bottom-start" class="btn btn-sm btn-outline-primary dropdown-toggle">'.s("Encaisser").'</a>';
				$h .= '<div class="dropdown-list">';
					$h .= '<div class="dropdown-title">'.s("Encaisser {value}", \util\TextUi::money($eSubscription['amountPayable'])).'</div>';
					foreach($eSubscription['cMethod'] as $eMethod) {
						$h .= '<a '.attrs(self::getPost($eDistribution, $eProducer, $eSubscription, $forProducer) + ['data-ajax' => '/amap/sheet:doPay', 'post-method' => $eMethod['id']]).' class="dropdown-item">'.encode($eMethod['name']).'</a>';
					}
				$h .= '</div>';
			$h .= '</div>';

		}

		return $h;

	}

	/**
	 * La case de l'émargement, enregistrée au geste. Avant le jour de la distribution elle est éteinte :
	 * la feuille s'ouvre et s'imprime la veille, mais un panier ne s'émarge qu'une fois servi. Une distribution annulée ne sert rien, et sa feuille reste ouverte par son adresse.
	 */
	protected static function getCollect(Distribution $eDistribution, Producer $eProducer, Subscription $eSubscription, bool $forProducer, bool $collect): string {

		$attributes = self::getPost($eDistribution, $eProducer, $eSubscription, $forProducer) + [
			'data-ajax' => $eSubscription['collected'] ? '/amap/sheet:doCollectCancel' : '/amap/sheet:doCollect',
			'disabled' => ($collect === FALSE or ($eSubscription['collected'] === FALSE and $eSubscription['collectable'] === FALSE))
		];

		return \util\TextUi::switch($attributes, $eSubscription['collected'], textOn: s("Oui"), textOff: s("Non"));

	}

	/**
	 * Les absents du point, chacun avec son producteur quand la feuille en montre plusieurs, et la date
	 * où son panier est reporté quand il l'est.
	 */
	protected function getAbsents(\shop\Point $ePoint, bool $forProducer): string {

		// Sans absent, rien ne se dit : un titre suivi d'une phrase qui annonce qu'il n'y a rien occupe
		// autant de place qu'une liste, pour une information que l'absence de liste donne déjà.
		if($ePoint['cSubscriptionDistributionAbsent']->empty()) {
			return '';
		}

		$h = '<h3>'.s("Absents").'</h3>';

		$h .= '<ul>';

			foreach($ePoint['cSubscriptionDistributionAbsent'] as $eSubscriptionDistribution) {

				$h .= '<li>';
					$h .= self::getPickup($eSubscriptionDistribution['subscription']);
					$h .= self::getPickupHolder($eSubscriptionDistribution['subscription'], 'span', 'color-muted ml-1');

					if($forProducer === FALSE) {
						$h .= ' <span class="color-muted">'.encode($eSubscriptionDistribution['eProducer']['producer']['name']).'</span>';
					}

					if($eSubscriptionDistribution['postponedTo']->notEmpty()) {
						$day = lcfirst(DistributionUi::getDistributionTitle($eSubscriptionDistribution['postponedTo']));
						$label = $eSubscriptionDistribution['advanced']
							? match($eSubscriptionDistribution['status']) {
								SubscriptionDistribution::ABSENT => s("avancé au {value}", $day),
								SubscriptionDistribution::DEDUCTED => s("avancé au {value} puis déduit", $day)
							}
							: match($eSubscriptionDistribution['status']) {
								SubscriptionDistribution::ABSENT => s("reporté au {value}", $day),
								SubscriptionDistribution::DEDUCTED => s("reporté au {value} puis déduit", $day)
							};
						$h .= ' <span class="color-muted">'.$label.'</span>';
					}
				$h .= '</li>';

			}

		$h .= '</ul>';

		return $h;

	}

	/**
	 * La feuille imprimée. Pour le bureau, une page de récapitulatif en tête (`getPdfSummary()`), puis
	 * une page par producteur et par point où il sert quelqu'un : une page vide partirait vers un point
	 * ou un producteur que personne n'attend, et le récapitulatif dit déjà qui ne sert rien. Le
	 * producteur imprime ses seules pages, et garde la sienne quand elle est vide : c'est ce qu'il est
	 * venu lire. La feuille que le bureau borne à un producteur (`$eProducerSelected`) est la même que
	 * la sienne, sans récapitulatif.
	 *
	 * Sur chaque page, ses rangs dans le même ordre que l'écran, et une colonne à signer à la place de
	 * la case, même pour un panier déjà émargé à l'écran. Un panier reporté y nomme sa date d'origine,
	 * qui seule explique sa quantité.
	 */
	public function getPdf(Distribution $eDistribution, \Collection $cProducer, Producer $eProducer = new Producer(), Producer $eProducerSelected = new Producer()): string {

		$cPointSheet = $eDistribution['cPointSheet'];

		// Les pages retenues se choisissent avant d'en construire aucune, chacune lisant toutes ses
		// souscriptions pour rien si elle part ensuite au rebut.
		$retained = [];

		foreach($cPointSheet as $ePoint) {

			foreach($cProducer as $producerId => $eProducerPage) {

				if($ePoint['ccSubscription'][$producerId]->notEmpty()) {
					$retained[] = [$ePoint, $producerId];
				}

			}

		}

		$eProducerAlone = $eProducer->notEmpty() ? $eProducer : $eProducerSelected;

		if($retained === [] and $eProducerAlone->notEmpty()) {
			$retained[] = [$cPointSheet->first(), $eProducerAlone['id']];
		}

		$h = \main\PdfUi::getPage();

		if($eProducerAlone->empty()) {
			$h .= $this->getPdfSummary($eDistribution, $cProducer);
		}

		foreach($retained as [$ePoint, $producerId]) {
			$h .= $this->getPdfPage($eDistribution, $ePoint, $cProducer[$producerId], $ePoint['ccSubscription'][$producerId]);
		}

		return $h;

	}

	/**
	 * Le récapitulatif du bureau, ce que le permanencier lit avant d'ouvrir : qui tient quel poste, puis
	 * par point ce que chaque producteur sert, les paniers à remettre et les absents. Un producteur qui
	 * ne sert personne à un point s'y dit en une ligne, sans page à lui.
	 */
	protected function getPdfSummary(Distribution $eDistribution, \Collection $cProducer): string {

		$cPointSheet = $eDistribution['cPointSheet'];
		$singlePoint = ($cPointSheet->count() === 1);

		$h = '<div class="amap-sheet-pdf amap-sheet-pdf-summary">';

			$h .= $this->getPdfHead(
				$eDistribution['amap'],
				DistributionUi::getDistributionTitle($eDistribution),
				implode(' · ', array_merge([s("Récapitulatif")], $singlePoint ? self::getPointContext($eDistribution, $cPointSheet->first()) : []))
			);

			if($singlePoint) {
				$h .= $this->getPdfDuties($cPointSheet->first()['cDuty'], 'h3');
			}

			foreach($cPointSheet as $ePoint) {

				// Une date d'un seul point le nomme dans la tête du document, comme l'écran.
				if($singlePoint) {
					$h .= '<h3>'.s("Producteurs").'</h3>';
				} else {

					$slot = DistributionUi::getPointSlotValue($eDistribution, $ePoint);

					$h .= '<h3>'.encode($ePoint['name']).'</h3>';

					if($slot !== NULL) {
						$h .= '<p>'.mb_ucfirst($slot).'</p>';
					}

					$h .= $this->getPdfDuties($ePoint['cDuty'], 'h4');

				}

				$h .= $this->getPdfSummaryPoint($ePoint, $cProducer);
				$h .= $this->getAbsents($ePoint, FALSE);

			}

			$h .= \main\PdfUi::getFooter($eDistribution['amap'], s("Feuille de distribution"));

		$h .= '</div>';

		return $h;

	}

	/**
	 * Qui tient quel poste, sous son titre. Une date de plusieurs points les range sous le titre de
	 * chaque point, d'où le niveau du titre en paramètre.
	 */
	protected function getPdfDuties(\Collection $cDuty, string $tag): string {

		if($cDuty->empty()) {
			return '';
		}

		$h = '<'.$tag.'>'.s("Permanences").'</'.$tag.'>';

		$h .= '<table class="tr-even td-vertical-align-top amap-sheet-pdf-table">';
			$h .= '<tbody>';
				foreach($cDuty as $eDuty) {
					$h .= '<tr>';
						$h .= '<td class="amap-sheet-pdf-summary-name">'.encode($eDuty['name']).'</td>';
						$h .= '<td>'.DutyUi::getDeckRowVolunteers($eDuty).'</td>';
					$h .= '</tr>';
				}
			$h .= '</tbody>';
		$h .= '</table>';

		return $h;

	}

	/** Une ligne par producteur qui sert quelqu'un à ce point, le compte des paniers, et ceux qui ne servent personne. */
	protected function getPdfSummaryPoint(\shop\Point $ePoint, \Collection $cProducer): string {

		$serving = [];
		$idle = [];

		foreach($cProducer as $producerId => $eProducer) {

			$subscriptions = $ePoint['ccSubscription'][$producerId]->count();

			if($subscriptions > 0) {
				$serving[] = [$eProducer, $subscriptions];
			} else {
				$idle[] = encode($eProducer['producer']['name']);
			}

		}

		if($serving === []) {
			return '<p>'.s("Personne ne retire de produits à ce point de retrait ce jour-là.").'</p>';
		}

		$h = '<table class="tr-even td-vertical-align-top amap-sheet-pdf-table">';
			$h .= '<tbody>';
				foreach($serving as [$eProducer, $subscriptions]) {
					$h .= '<tr>';
						$h .= '<td class="amap-sheet-pdf-summary-name">'.encode($eProducer['producer']['name']).'</td>';
						$h .= '<td>'.p("{value} adhérent à servir", "{value} adhérents à servir", $subscriptions).'</td>';
					$h .= '</tr>';
				}
			$h .= '</tbody>';
		$h .= '</table>';

		if($ePoint['baskets'] !== []) {
			$h .= '<p>'.implode(' · ', array_map(fn(array $basket) => \util\TextUi::number($basket['number'], NULL).' '.encode($basket['name']), $ePoint['baskets'])).'</p>';
		}

		if($idle !== []) {
			$h .= '<p>'.s("Personne à servir chez {producers}.", ['producers' => SubscriptionPaymentUi::getList($idle)]).'</p>';
		}

		return $h;

	}

	/**
	 * La tête de chaque page, en bande : la marque à gauche, la structure, la date et le lieu au centre, le
	 * logo à droite. Les morceaux sont ceux de la charte (`\main\PdfUi`), la bande est rangée par
	 * `sheet.css` : une page d'adhérents garde ainsi sa hauteur pour la liste.
	 */
	protected function getPdfHead(\structure\Structure $eStructure, string $title, string $meta): string {

		$h = '<div class="amap-sheet-pdf-head">';
			$h .= \main\PdfUi::getHeader();
			$h .= \main\PdfUi::getStructure($eStructure, $title, $meta);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une page d'un producteur à un point. Chaque adhérent tient son `tbody`, que l'impression ne coupe pas
	 * d'une page à l'autre, avec un produit par ligne : le nom, le règlement et la case à signer couvrent
	 * toutes ses lignes. Une quantité de 1 est la règle et s'efface, une autre se lit d'abord.
	 */
	protected function getPdfPage(Distribution $eDistribution, \shop\Point $ePoint, Producer $eProducer, \Collection $cSubscription): string {

		$h = '<div class="amap-sheet-pdf">';

			$h .= $this->getPdfHead(
				$eProducer['producer'],
				DistributionUi::getDistributionTitle($eDistribution),
				implode(' · ', array_merge([encode($eDistribution['amap']['name'])], self::getPointContext($eDistribution, $ePoint)))
			);

			if($eProducer['legalNameDistinct']) {
				$h .= '<h3>'.encode($eProducer['producer']['name']).'</h3>';
			}

			if($cSubscription->empty()) {
				$h .= '<p>'.s("Aucun adhérent à servir ce jour-là.").'</p>';
			} else {

				$h .= '<table class="tbody-even amap-sheet-pdf-table">';

					$h .= '<thead class="amap-sheet-pdf-thead"><tr>';
						$h .= '<th>'.s("Adhérent").'</th>';
						$h .= '<th class="amap-sheet-pdf-product">'.s("Produits").'</th>';
						$h .= '<th class="amap-sheet-pdf-quantity">'.s("Quantité").'</th>';
						$h .= '<th class="td-min-content">'.s("Règlement").'</th>';
						$h .= '<th class="amap-sheet-pdf-signature">'.s("Signature").'</th>';
					$h .= '</tr></thead>';

					foreach($cSubscription as $eSubscription) {
						$h .= $this->getPdfMember($eDistribution, $eProducer, $eSubscription);
					}

				$h .= '</table>';

			}

			$h .= \main\PdfUi::getFooter($eProducer['producer'], s("Feuille de distribution"));

		$h .= '</div>';

		return $h;

	}

	protected function getPdfMember(Distribution $eDistribution, Producer $eProducer, Subscription $eSubscription): string {

		$cSubscriptionLine = $eSubscription['cSubscriptionLine'];
		$rowspan = ($cSubscriptionLine->count() > 1) ? ' rowspan="'.$cSubscriptionLine->count().'"' : '';

		$h = '<tbody class="amap-sheet-pdf-member">';

			$first = TRUE;

			foreach($cSubscriptionLine as $eSubscriptionLine) {

				$h .= '<tr>';

					if($first) {
						$h .= '<td'.$rowspan.'>';
							$h .= '<b class="amap-sheet-pdf-name">'.self::getPickup($eSubscription).'</b>';
							$h .= self::getPickupHolder($eSubscription, 'div', 'util-annotation');
							foreach($eSubscription['cDistributionPostponed'] as $eDistributionPostponed) {
								$h .= '<div class="util-annotation">'.self::getPostponedFrom($eDistributionPostponed).'</div>';
							}
						$h .= '</td>';
					}

					$number = \util\TextUi::number($eSubscriptionLine['numberDistribution'], NULL);

					$h .= '<td>'.encode($eSubscriptionLine['product']['name']).'</td>';
					$h .= '<td class="amap-sheet-pdf-quantity">'.(($eSubscriptionLine['numberDistribution'] === 1.0) ? '<span class="color-muted">'.$number.'</span>' : '<b class="font-xl">'.$number.'</b>').'</td>';

					if($first) {
						// Le document se tient au point de distribution, sous les yeux de tous : une cagnotte
						// n'y dit aucun montant (architecture 2.3), quand la vente du jour garde le sien, que
						// le permanencier encaisse.
						$h .= '<td class="td-min-content font-sm"'.$rowspan.'>'.match($eSubscription['paymentMode']) {
							Contract::WALLET => self::getPdfWallet($eSubscription),
							Contract::SALE, Contract::INVOICE, Contract::SCHEDULE => self::getPayment($eDistribution, $eProducer, $eSubscription, FALSE, ['credit' => FALSE, 'pay' => FALSE])
						}.'</td>';
						$h .= '<td class="amap-sheet-pdf-signature"'.$rowspan.'></td>';
					}

				$h .= '</tr>';

				$first = FALSE;

			}

		$h .= '</tbody>';

		return $h;

	}

	/**
	 * La feuille d'émargement du bureau, posée sur la table du point de distribution, où chaque adhérent
	 * la lit en signant : une ligne par personne qui retire (`SheetLib::fillPointsPickup()`), ses
	 * contrats du jour par leur nom, et une case à signer. Elle ne dit ni produit, ni quantité, ni
	 * règlement, que la feuille de chaque producteur garde. Une suite de pages par point de retrait, et
	 * une date où personne ne retire rien garde sa page, qui le dit.
	 */
	public function getPdfSigning(Distribution $eDistribution): string {

		$cPointSheet = $eDistribution['cPointSheet'];

		$cPointRetained = $cPointSheet->find(fn(\shop\Point $ePoint) => $ePoint['ccSubscriptionPickup']->notEmpty());

		if($cPointRetained->empty()) {
			$cPointRetained = new \Collection([$cPointSheet->first()]);
		}

		$h = \main\PdfUi::getPage();

		foreach($cPointRetained as $ePoint) {
			$h .= $this->getPdfSigningPage($eDistribution, $ePoint);
		}

		return $h;

	}

	protected function getPdfSigningPage(Distribution $eDistribution, \shop\Point $ePoint): string {

		$h = '<div class="amap-sheet-pdf">';

			$h .= $this->getPdfHead(
				$eDistribution['amap'],
				DistributionUi::getDistributionTitle($eDistribution),
				implode(' · ', array_merge([s("Feuille d'émargement")], self::getPointContext($eDistribution, $ePoint)))
			);

			if($ePoint['ccSubscriptionPickup']->empty()) {
				$h .= '<p>'.s("Aucun adhérent à servir ce jour-là.").'</p>';
			} else {

				$h .= '<table class="tbody-even amap-sheet-pdf-table amap-sheet-pdf-signing">';

					$h .= '<thead class="amap-sheet-pdf-thead"><tr>';
						$h .= '<th class="amap-sheet-pdf-signing-member">'.s("Adhérent").'</th>';
						$h .= '<th>'.s("Contrats").'</th>';
						$h .= '<th class="amap-sheet-pdf-signature">'.s("Signature").'</th>';
					$h .= '</tr></thead>';

					foreach($ePoint['ccSubscriptionPickup'] as $cSubscription) {
						$h .= $this->getPdfSigningMember($cSubscription);
					}

				$h .= '</table>';

			}

			$h .= \main\PdfUi::getFooter($eDistribution['amap'], s("Feuille d'émargement"));

		$h .= '</div>';

		return $h;

	}

	/**
	 * Une personne qui retire et ses contrats, un par ligne : son nom et la case à signer couvrent toutes
	 * ses lignes. Un contrat dont plusieurs paniers arrivent ce jour-là, par un report, en dit le nombre
	 * et la date d'origine. Un contrat qui porte le nom de celui d'un autre producteur se nomme avec lui.
	 */
	protected function getPdfSigningMember(\Collection $cSubscription): string {

		$eSubscriptionFirst = $cSubscription->first();
		$rowspan = ($cSubscription->count() > 1) ? ' rowspan="'.$cSubscription->count().'"' : '';

		$h = '<tbody class="amap-sheet-pdf-member">';

			$first = TRUE;

			foreach($cSubscription as $eSubscription) {

				$baskets = $eSubscription['cSubscriptionDistributionServed']->count();

				$h .= '<tr>';

					if($first) {
						$h .= '<td'.$rowspan.'>';
							$h .= '<b class="amap-sheet-pdf-name">'.self::getPickup($eSubscriptionFirst).'</b>';
							$h .= self::getPickupHolder($eSubscriptionFirst, 'div', 'util-annotation');
						$h .= '</td>';
					}

					$h .= '<td>';
						$h .= encode($eSubscription['contract']['name']);
						if($eSubscription['eProducerHomonym']->notEmpty()) {
							$h .= ' <span class="color-muted">· '.encode($eSubscription['eProducerHomonym']['producer']['name']).'</span>';
						}
						if($baskets > 1) {
							$h .= ' <b>×&nbsp;'.$baskets.'</b>';
						}
						foreach($eSubscription['cDistributionPostponed'] as $eDistributionPostponed) {
							$h .= '<div class="util-annotation">'.self::getPostponedFrom($eDistributionPostponed).'</div>';
						}
					$h .= '</td>';

					if($first) {
						$h .= '<td class="amap-sheet-pdf-signature"'.$rowspan.'></td>';
					}

				$h .= '</tr>';

				$first = FALSE;

			}

		$h .= '</tbody>';

		return $h;

	}

}
?>
