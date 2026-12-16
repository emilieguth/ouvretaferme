<?php
namespace amap;

class Producer extends ProducerElement {

	public static function getSelection(): array {

		return parent::getSelection() + [
			// `status` pour les gestes qui ouvrent du neuf, qu'une AMAP fermée refuse (`Contract::acceptCreate()`),
			// `createdAt` pour les pastilles d'aide, qui ne paraissent que sur une AMAP de moins de trois mois
			// (`StartLib::hasHelp()`).
			'amap' => ['type', 'status', 'createdAt'],
			'producer' => \structure\StructureElement::getSelection()
		];

	}

	/**
	 * Les deux portes de R-77, et chacune celle de sa famille : le collectif pour l'AMAP qui a
	 * rattaché, **le commerce** pour la ferme qui livre.
	 *
	 * ⚠️ `canSelling()` et non `canManage()` côté ferme : lire ce que sa structure livre est une
	 * question de commerce, et c'est la garde que porte déjà l'écran (`page/index.p.php`). Les deux
	 * ne coïncident pas — 174 membres actifs du parc portent un rôle `selling` sans être
	 * administrateurs —, et deux règles qui disent qui lit la même chose finissent par diverger.
	 * Le retrait, lui, reste à `canManage()` : partir n'est pas du commerce.
	 *
	 * La troisième porte est celle du référent, qui ne lit que les producteurs qu'il suit. La liste
	 * d'identifiants vient de la mémoïsation de `structure\Structure`, celle-là même que
	 * `canAmapCollective()` a déjà payée pour laisser entrer : une seule lecture sert le droit
	 * d'entrer et le droit de lire chaque fiche.
	 */
	public function canRead(): bool {

		$this->expects(['id', 'amap', 'producer']);

		return (
			$this['amap']->canManage() or
			$this['producer']->canSelling() or
			in_array($this['id'], ReferentLib::getMemorizedProducerIdsByAmap($this['amap']), TRUE)
		);

	}

	/**
	 * L'historique des règlements d'un adhérent (`page/subscriptionPayment.p.php`) : le bureau, qui en lit
	 * la part de la cagnotte, et l'équipe commerciale de la ferme, qui en lit tout. C'est `canRead()` sans
	 * la porte du référent : il lit la fiche du producteur, pas ce que ses adhérents lui règlent.
	 */
	public function canReadPayments(): bool {

		$this->expects(['amap', 'producer']);

		return (
			$this['amap']->canManage() or
			$this['producer']->canSelling()
		);

	}

	/**
	 * ⚠️ Épinglé et non hérité : `canWrite()` retombe sur `canRead()` et `canCreate`/`canUpdate`/
	 * `canDelete` sur `canWrite()` (`framework/core/Data.php`). La lecture s'ouvrant à la ferme,
	 * l'héritage lui aurait donné la présentation que l'AMAP écrit d'elle.
	 */
	public function canWrite(): bool {

		$this->expects(['amap']);
		return $this['amap']->canManage();

	}

	/**
	 * Le retrait par le bureau et le départ de la ferme sont la même transition, donc le même droit
	 * à deux portes : celui qui tient l'AMAP retire, celui qui tient la ferme s'en va.
	 */
	public function canArchive(): bool {

		$this->expects(['amap', 'producer']);
		return ($this['amap']->canManage() or $this['producer']->canManage());

	}

	public function acceptArchive(): bool {

		$this->expects(['status']);
		return ($this['status'] === Producer::ACTIVE);

	}

	/**
	 * Les deux questions d'un coup, pour l'écran : un geste qui s'affiche là où l'action refusera
	 * fait porter la règle à l'utilisateur, après coup.
	 *
	 * ⚠️ Les trois `assert*` de cette classe ouvrent par `assertAll()`, comme ceux du cadriciel
	 * (`framework/core/Data.php:2011-2023`) : un module qui le surcharge ferme tous ses gestes d'un
	 * coup, et un `assert*` qui l'oublie resterait ouvert seul.
	 */
	public function assertArchive(): bool {
		return ($this->assertAll() and $this->acceptArchive() and $this->canArchive());
	}

	/**
	 * Réactiver est au bureau seul : la ferme qui est partie ne se réadmet pas.
	 *
	 * ⚠️ Le libellé d'écran est « Réactiver », le mot du produit (7 contre 2) ; le nom de méthode
	 * reste `restore()`, celui du code (`restore` 7 fois dans le dépôt, `reactivate` 0). Les deux
	 * décomptes sont indépendants et aucun ne corrige l'autre.
	 *
	 * ⚠️ Sa paire est neuve plutôt que `canUpdate()`/`acceptUpdate()`, et c'est ce qui garde la
	 * présentation fermée : `acceptUpdate()` refuse toute écriture sur une ligne retirée, et il
	 * continue de la refuser — seul ce chemin-ci ouvre, et il n'écrit que `status`.
	 */
	public function canRestore(): bool {

		$this->expects(['amap']);
		return $this['amap']->canManage();

	}

	const RESTORE_REFUSED_STATUS = 'status';
	const RESTORE_REFUSED_CLOSED = 'closed';
	const RESTORE_REFUSED_FULL = 'full';
	const RESTORE_REFUSED_LEGAL = 'legal';

	/** Ce que lit `Structure::getLegalMissing()` sur la structure qui livre. */
	const LEGAL_SELECTION = ['isLegal', 'legalName', 'legalCity', 'siret', 'legalCountry'];

	/**
	 * Pourquoi ce producteur ne se rétablit pas, ou `NULL` s'il se rétablit. Rétablir le fait livrer de
	 * nouveau : une AMAP fermée ou pleine n'en reprend pas, et une structure sans ses informations
	 * légales n'y entre pas (`ProducerLib::restore()`). Ce dernier refus se lève en complétant la
	 * structure, et il est le seul : chaque refus est donc nommé, `acceptRestore()` les réunit pour la
	 * page de réactivation.
	 *
	 * La structure passe avant une AMAP pleine : c'est le seul refus que le producteur lève lui-même,
	 * donc celui que le bureau doit lire d'abord, et l'ordre de `ProducerLib::restore()`.
	 *
	 * `amapFull` se compte une fois pour toute la liste (`ProducerLib::isFull()`, posé par la page), et
	 * `ProducerLib::restore()` le recompte sous verrou au moment d'écrire.
	 */
	public function getRestoreRefusal(): ?string {

		$this->expects(['status', 'amap' => ['status'], 'amapFull']);

		if($this['status'] !== Producer::ARCHIVED) {
			return self::RESTORE_REFUSED_STATUS;
		}

		if($this['amap']->active() === FALSE) {
			return self::RESTORE_REFUSED_CLOSED;
		}

		// Attendues ici seulement : une ligne retirée d'une AMAP fermée, ou une ligne active, n'a pas à charger sa structure
		$this->expects(['producer' => self::LEGAL_SELECTION]);

		if($this['producer']->getLegalMissing() !== []) {
			return self::RESTORE_REFUSED_LEGAL;
		}

		if($this['amapFull'] !== FALSE) {
			return self::RESTORE_REFUSED_FULL;
		}

		return NULL;

	}

	public function acceptRestore(): bool {
		return ($this->getRestoreRefusal() === NULL);
	}

	public function assertRestore(): bool {
		return ($this->assertAll() and $this->acceptRestore() and $this->canRestore());
	}

	/**
	 * « Créditer » une cagnotte d'un chèque reçu est le même geste à deux portes, comme le retrait :
	 * le bureau reçoit les chèques à la distribution, le producteur chez lui, et tous deux créditent
	 * la même cagnotte (architecture CAG, 2.3). Le droit est celui de gérer, et non de vendre :
	 * créditer écrit un règlement.
	 */
	public function canCredit(): bool {

		$this->expects(['amap', 'producer']);
		return ($this['amap']->canManage() or $this['producer']->canManage());

	}

	/**
	 * Le crédit est un chèque reçu (`WalletLib::credit()`) : il demande un producteur qui accepte encore
	 * les chèques, et le geste ne se montre pas ailleurs. Le statut du rattachement n'y entre pas : un
	 * producteur retiré livre encore les paniers qu'il doit, que la cagnotte règle
	 * (`ProducerLib::getOwingSql()`), et ce que ses adhérents lui doivent se crédite après.
	 */
	public function acceptCredit(): bool {

		$this->expects(['producer']);

		$eMethodCheck = \payment\MethodLib::getByFqn($this['producer'], \payment\MethodLib::CHECK);

		return (
			$eMethodCheck->notEmpty() and
			SubscriptionPaymentLib::getMethods($this['producer'])->offsetExists($eMethodCheck['id'])
		);

	}

	public function assertCredit(): bool {
		return ($this->assertAll() and $this->acceptCredit() and $this->canCredit());
	}

	/**
	 * Les règles de retrait sont à la ferme qui livre, pas au bureau qui l'a rattachée : elle dit qui
	 * peut poser une absence sur ses paniers et quand elle annonce leur contenu.
	 *
	 * ⚠️ Épinglé et non `canWrite()`, qui reste au bureau pour `description`, la présentation que
	 * l'AMAP écrit de la ferme. C'est la garde de `Contract::canWrite()` et non celle de
	 * `Contract::canPrepare()`, qui ouvre au collectif les réglages d'un contrat, et c'est voulu : ces
	 * règles étaient des colonnes du contrat que la ferme seule écrivait, elles ne changent pas
	 * d'acteur en changeant de table.
	 */
	public function canUpdateDelivery(): bool {

		$this->expects(['producer']);
		return $this['producer']->canManage();

	}

	public function assertUpdateDelivery(): bool {
		return ($this->assertAll() and $this->acceptUpdate() and $this->canUpdateDelivery());
	}

	/**
	 * La copie des nouvelles souscriptions (R-73) part à l'adresse de la structure qui livre, et
	 * c'est elle seule qui choisit ce qu'elle reçoit. Le bureau qui l'a rattachée n'y a pas la main.
	 */
	public function canUpdateEmail(): bool {

		$this->expects(['producer']);
		return $this['producer']->canManage();

	}

	public function assertUpdateEmail(): bool {
		return ($this->assertAll() and $this->acceptUpdate() and $this->canUpdateEmail());
	}

	/**
	 * Laisser l'AMAP gérer ses contrats en son nom (`Contract::canCompose()`) est un engagement de la
	 * structure qui livre envers les adhérents : elle seule accorde et refuse, jamais le bureau qui l'a
	 * rattachée, sans quoi le bureau s'ouvrirait lui-même un droit que la ferme ne lui a pas confié. Elle
	 * retire aussi son accord. Le bureau demande, relance, annule et retire (`canRequestManage()`) : ces
	 * gestes ferment un droit ou renvoient une demande, aucun n'en ouvre.
	 */
	public function canUpdateManage(): bool {

		$this->expects(['producer']);
		return $this['producer']->canManage();

	}

	public function assertUpdateManage(): bool {
		return ($this->assertAll() and $this->acceptUpdate() and $this->canUpdateManage());
	}

	/**
	 * Le nombre de jours qu'une nouvelle demande du bureau attend après la précédente (`manageRequestedAt`) ou
	 * après la dernière réponse, un refus ou un retrait de la structure comme du bureau (`manageAnsweredAt`) : la
	 * demande est un courriel au producteur, et un refus ne se redemande pas le lendemain, pas plus qu'une demande
	 * qu'un retrait du rattachement a close. Le producteur, lui, accorde à tout moment (décidé le 2026-11-29).
	 */
	const MANAGE_REQUEST_DELAY = 30;

	/**
	 * L'AMAP gère-t-elle les contrats de ce producteur en son nom, sur la ligne que la requête a lue : un
	 * rattachement actif, l'accord du producteur et une structure qui livre encore. L'état seul, sans le
	 * droit de qui le lit, que `Contract::canCompose()` pèse ensuite.
	 *
	 * L'état de la structure qui livre se lit en dernier, une fois par requête (`ProducerLib::isMemorizedProducerActive()`),
	 * comme la liste des référents dans `Contract::canCompose()` : chaque écran d'un contrat demande la composition,
	 * et le charger avec chaque ligne coûterait une requête à tous les gestes, accord ou non.
	 */
	public function isManaged(): bool {

		$this->expects(['status', 'manage', 'producer']);

		return (
			$this['status'] === Producer::ACTIVE and
			$this['manage'] === Producer::GRANTED and
			ProducerLib::isMemorizedProducerActive($this['producer'])
		);

	}

	/**
	 * Demander la gestion, relancer ou annuler la demande, retirer l'autorisation sont au bureau de l'AMAP
	 * seul.
	 */
	public function canRequestManage(): bool {

		$this->expects(['amap']);
		return $this['amap']->canManage();

	}

	/**
	 * Une demande s'envoie sur un rattachement actif d'une structure qui livre encore, sans autorisation ni
	 * demande en cours, et une fois passé le délai qui suit la dernière demande ou la dernière réponse.
	 */
	public function acceptRequestManage(): bool {

		$this->expects(['status', 'manage', 'manageRequestedAt', 'manageAnsweredAt', 'producer' => ['status']]);

		if(
			$this['status'] !== Producer::ACTIVE or
			$this['producer']->active() === FALSE or
			in_array($this['manage'], [Producer::NONE, Producer::REFUSED], TRUE) === FALSE
		) {
			return FALSE;
		}

		return ($this->isManageRequestDelayed() === FALSE);

	}

	public function assertRequestManage(): bool {
		return ($this->assertAll() and $this->acceptRequestManage() and $this->canRequestManage());
	}

	/**
	 * Le bureau retire une autorisation accordée sur un rattachement actif. La structure qui livre n'a pas à
	 * être active : fermer un droit reste toujours possible.
	 */
	public function acceptRemoveManage(): bool {

		$this->expects(['status', 'manage']);

		return (
			$this['status'] === Producer::ACTIVE and
			$this['manage'] === Producer::GRANTED
		);

	}

	public function assertRemoveManage(): bool {
		return ($this->assertAll() and $this->acceptRemoveManage() and $this->canRequestManage());
	}

	/** Le bureau annule une demande restée sans réponse, sur un rattachement actif. */
	public function acceptCancelManage(): bool {

		$this->expects(['status', 'manage']);

		return (
			$this['status'] === Producer::ACTIVE and
			$this['manage'] === Producer::REQUESTED
		);

	}

	public function assertCancelManage(): bool {
		return ($this->assertAll() and $this->acceptCancelManage() and $this->canRequestManage());
	}

	/**
	 * La relance renvoie le courriel de la demande : comme la demande, elle ne part qu'à une structure qui livre
	 * encore. Une seule par jour, que `isManageRequestedToday()` dit à part pour rendre sa propre alerte.
	 */
	public function acceptRemindManage(): bool {

		$this->expects(['status', 'manage', 'producer' => ['status']]);

		return (
			$this['status'] === Producer::ACTIVE and
			$this['manage'] === Producer::REQUESTED and
			$this['producer']->active()
		);

	}

	public function assertRemindManage(): bool {
		return ($this->assertAll() and $this->acceptRemindManage() and $this->canRequestManage());
	}

	/** La demande, ou sa dernière relance, est-elle partie aujourd'hui. */
	public function isManageRequestedToday(): bool {

		$this->expects(['manageRequestedAt']);

		return ($this['manageRequestedAt'] !== NULL and substr($this['manageRequestedAt'], 0, 10) === \Clock::date());

	}

	/** Le délai qui suit la dernière demande ou la dernière réponse court-il encore. */
	public function isManageRequestDelayed(): bool {

		$availableAt = $this->getManageRequestAvailableAt();

		return ($availableAt !== NULL and $availableAt > \Clock::datetime());

	}

	/** Le moment à partir duquel le bureau peut redemander, ou `NULL` si ni demande ni réponse ne le retient. */
	public function getManageRequestAvailableAt(): ?string {

		$this->expects(['manageRequestedAt', 'manageAnsweredAt']);

		$dates = array_filter([$this['manageRequestedAt'], $this['manageAnsweredAt']]);

		if($dates === []) {
			return NULL;
		}

		return date('Y-m-d H:i:s', strtotime(max($dates).' +'.self::MANAGE_REQUEST_DELAY.' days'));

	}

	/**
	 * Le bureau pose les dates, le producteur y choisit les siennes (décidé le 2026-11-20) : le même panneau
	 * s'ouvre aux deux, et le dernier qui enregistre l'emporte, sans demande ni accord. Deux portes comme
	 * `canArchive()`, jugées sur l'AMAP et la structure du rattachement : l'identifiant d'un autre
	 * rattachement porte d'autres structures.
	 *
	 * ⚠️ Épinglé et non `canUpdate()`, qui reste au bureau pour `description`.
	 */
	public function canUpdateDates(): bool {

		$this->expects(['amap', 'producer']);
		return ($this['amap']->canManage() or $this['producer']->canManage());

	}

	/**
	 * Les dates se choisissent parmi les distributions actives à venir de l'AMAP : sans aucune, il n'y
	 * a rien à choisir. Le compte est posé par la page (`DistributionLib::fillDistributionsDesignableByProducers()`,
	 * ou le compte de `getUpcomingByAmap()` déjà lue), qui le lit sur le même `CURRENT_DATE` que les
	 * routes du panneau.
	 */
	public function acceptUpdateDates(): bool {

		$this->expects(['distributionsDesignable']);
		return ($this['distributionsDesignable'] > 0);

	}

	public function assertUpdateDates(): bool {
		return ($this->assertAll() and $this->acceptUpdate() and $this->acceptUpdateDates() and $this->canUpdateDates());
	}

	public function acceptCreate(): bool {

		$this->expects(['amap' => ['type', 'status']]);

		return (
			$this['amap']->isAmap() and
			$this['amap']->active()
		);

	}

	/**
	 * ⚠️ Sur `acceptUpdate()` et non sur `acceptWrite()`, dont `acceptCreate()` ci-dessus est déjà
	 * sorti : une ligne neuve ne porte pas encore de statut. Filtrer la lecture ne suffit pas,
	 * `ModulePage` résout l'élément d'une écriture par `getById()` et jamais par un accesseur borné.
	 */
	public function acceptUpdate(): bool {

		$this->expects(['status']);
		return ($this['status'] === Producer::ACTIVE);

	}

	public static function properties(\PropertyList $l): void {

		// La réponse de la structure qui livre, jugée sur l'état que la ligne portait avant elle (les étapes passent
		// avant l'écriture, `framework/core/Data.php`) : elle accorde depuis tout état sauf l'accord, le délai ne
		// freinant que le bureau, elle ne refuse qu'une demande en cours et ne retire qu'un accord. Elle n'écrit
		// jamais la demande, qui est au bureau (`ProducerLib::requestManage()`).
		$l->property('manage')
			->addAfterCheck('answer', function(string $manage): bool {

				$this->expects(['manage']);

				return match($manage) {
					Producer::GRANTED => ($this['manage'] !== Producer::GRANTED),
					Producer::REFUSED => ($this['manage'] === Producer::REQUESTED),
					Producer::NONE => ($this['manage'] === Producer::GRANTED),
					Producer::REQUESTED => FALSE
				};

			});

		$l->property('producer')
			->addAfterCheck('joinable', function(\structure\Structure $eStructure): bool {

				$this->expects(['cStructureJoinable']);

				return $this['cStructureJoinable']->offsetExists($eStructure['id']);

			});

		// La période borne le calendrier du panneau « Choisir les dates », donc ce que son enregistrement
		// touche, avec ou sans rythme (`ProducerLib::updateDates()`). Même règle que la période de
		// « Plusieurs dates » d'une boutique, que l'aperçu du calendrier applique aussi
		// (`DistributionHolderLib::getHolderCalendar()`) : deux ans au plus, refusés par cause comme à la
		// boutique (`shop\DateLib::getPeriodFailure()`), une borne absente (`period`), une fin avant le
		// début (`order`), une période trop longue (`long`).
		$period = function(string $failure): \Closure {

			return function(?string $datesEndAt, \PropertyList $l) use($failure): bool {

				$this->expects(['datesStartAt']);

				$l->skipIfInvalid(['datesStartAt']);

				return (\shop\DateLib::getPeriodFailure($this['datesStartAt'], $datesEndAt) !== $failure);

			};

		};

		$l->property('datesEndAt')
			->addAfterCheck('period', $period('periodEnd.check'))
			->addAfterCheck('order', $period('periodEnd.order'))
			->addAfterCheck('long', $period('periodEnd.long'));

	}

	/** La fin la plus lointaine de la période qui part de `datesStartAt`, que le refus `datesEndAt.long` nomme. */
	public function getDatesEndMax(): string {

		$this->expects(['datesStartAt']);

		return \shop\DateLib::getPeriodEndMax($this['datesStartAt']);

	}

}
?>
