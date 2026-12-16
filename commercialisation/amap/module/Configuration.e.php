<?php
namespace amap;

class Configuration extends ConfigurationElement {

	/**
	 * Les e-mails que règle la page Rappels aux adhérents, personnalisables par le bureau. Ils sont ici
	 * parce que la configuration porte leurs quatre réglages, alors que les e-mails eux-mêmes partent
	 * de trois modules différents.
	 */
	const CUSTOMIZE_REMIND_DISTRIBUTION = 'amap-remind-distribution';
	const CUSTOMIZE_REMIND_PAYMENT = 'amap-remind-payment';
	const CUSTOMIZE_REMIND_UNPAID = 'amap-remind-unpaid';
	const CUSTOMIZE_REMIND_DUTY = 'amap-remind-duty';

	/** Le numéro ISO de chaque jour de distribution, que le calcul du jour d'ouverture et le panneau partagent. */
	const WEEKDAYS = [
		Configuration::MONDAY => 1,
		Configuration::TUESDAY => 2,
		Configuration::WEDNESDAY => 3,
		Configuration::THURSDAY => 4,
		Configuration::FRIDAY => 5,
		Configuration::SATURDAY => 6,
		Configuration::SUNDAY => 7,
	];

	/**
	 * Les étapes de la mise en route que le bureau peut remettre à plus tard (`startPostponed`), dans
	 * l'ordre du parcours (`StartLib::getDone()`) : l'AMAP fonctionne sans un second administrateur et
	 * sans site, pas sans lieu, dates, producteurs ni adhérents.
	 */
	const START_POSTPONABLE = ['admin', 'website'];

	/**
	 * La fenêtre de commande d'une AMAP qui nait : celle que le socle propose à une boutique qui n'a
	 * encore aucune date (`\shop\DateLib::getWindowsByShop()`). Le bureau la déplace dans Paramètres,
	 * il ne la vide pas (`properties()`).
	 */
	const ORDER_WINDOW_DEFAULT = [
		'orderStartDays' => 3,
		'orderStartTime' => '08:00:00',
		'orderEndDays' => 1,
		'orderEndTime' => '23:59:00',
	];

	/**
	 * Les fonctionnalités qu'une AMAP allume ou éteint, dans l'ordre où `features` les range et où
	 * `ConfigurationUi::getFeatureLabels()` les nomme ; Paramètres pose chaque carte dans sa section.
	 * Une AMAP naît avec les rappels aux adhérents et la charte allumés, les autres éteintes
	 * (`FEATURES_DEFAULT`).
	 *
	 * Éteindre une fonctionnalité ne vide aucun de ses réglages : la rallumer les rend tels qu'ils
	 * étaient, délais des rappels, texte et PDF de la charte compris.
	 *
	 * ⚠️ Un module qui en dépend lit `hasFeature()`, jamais une autre colonne :
	 * `FeatureSentinelTest` l'impose à chaque module déclaré dans `amap.yml`.
	 */
	const FEATURES = ['duties', 'remind', 'membership', 'form', 'charter', 'shop'];

	/**
	 * Ce qu'une AMAP allume en naissant (`ConfigurationLib::createForStructure()`, décidé le
	 * 2026-12-07) : les rappels et la charte ne font rien tant que le bureau n'a réglé ni délai ni
	 * texte, et une AMAP qui les règle les trouve donc déjà ouverts.
	 */
	const FEATURES_DEFAULT = ['remind', 'charter'];

	/**
	 * Les tarifs viennent avec la ligne : une AMAP demande une cotisation dès qu'elle a un tarif, et
	 * tout ce qui lit les réglages pour le savoir lit donc aussi la liste. Le plus petit et le plus
	 * grand montant viennent avec elle, pour que l'annonce de la cotisation (« de 10 € à 20 € ») se
	 * lise sans calcul dans l'écran qui l'affiche.
	 */
	public static function getSelection(): array {

		return parent::getSelection() + [
			'cMembershipPrice' => new MembershipPriceModel()
				->select(MembershipPrice::getSelection())
				->sort(['id' => SORT_ASC])
				->delegateCollection('amap', 'id', propertyParent: 'amap'),
			'membershipPriceFrom' => self::getMembershipPriceSql('MIN'),
			'membershipPriceTo' => self::getMembershipPriceSql('MAX')
		];

	}

	private static function getMembershipPriceSql(string $function): \Sql {

		$mMembershipPrice = new MembershipPriceModel()
			->select(['amount' => new \Sql($function.'(s1.amount)', 'float')])
			->where('s1.amap', new \Sql('m1.amap'));

		return new \Sql((string)$mMembershipPrice->getSql(), 'float');

	}

	public function canRead(): bool {

		$this->expects(['amap']);
		return $this['amap']->canManage();

	}

	/**
	 * Une AMAP qui n'a pas allumé les permanences n'en règle ni le mode d'inscription ni le délai de
	 * rappel. La règle est une méthode parce que `addValidate:` n'accepte qu'un nom de méthode sans
	 * argument, et elle est ici parce qu'elle est l'état de cette ligne, pas un droit du membre.
	 */
	public function acceptUpdateDuty(): bool {

		return $this->hasFeature('duties');

	}

	/** Même règle et même raison que pour les permanences : un collectif qui n'a pas allumé le formulaire n'en règle ni les champs ni la capacité. */
	public function acceptUpdateForm(): bool {

		return $this->hasFeature('form');

	}

	/**
	 * La page des rappels règle aussi le rappel d'une permanence : elle reste ouverte aux permanences
	 * allumées sous des rappels éteints, et ne montre alors que lui.
	 */
	public function acceptUpdateRemind(): bool {

		return ($this->hasFeature('remind') or $this->hasFeature('duties'));

	}

	/** Même règle que pour le formulaire : une charte éteinte ne se rédige pas. */
	public function acceptUpdateCharter(): bool {

		return $this->hasFeature('charter');

	}

	/**
	 * La fenêtre de commande se règle quand quelque chose la lit : la boutique en ligne allumée, qui
	 * ouvre et ferme à ses bornes, ou un contrat en commande par date ouvert ou en brouillon qui prend
	 * encore des commandes, dont la fermeture vient de la fenêtre (`Contract::getOrderDeadline()`).
	 * Sans l'une ni l'autre, l'AMAP garde la sienne sans la montrer, et la pose des dates la recopie
	 * toujours. Boutique éteinte, seule la fermeture se règle (`ConfigurationLib::getPropertiesWindowPanel()`).
	 */
	public function acceptUpdateWindow(): bool {

		$this->expects(['ordersByDate']);

		return ($this->hasFeature('shop') or $this['ordersByDate']);

	}

	/**
	 * Remettre une étape de la mise en route à plus tard, ou les ramener toutes : la règle est celle du
	 * bloc qui les porte (`DashboardLib::getBlocks()`, `amap-start`), qu'une AMAP fermée ne montre plus.
	 */
	public function acceptStart(): bool {

		$this->expects(['amap']);

		return $this['amap']->acceptAmapDates();

	}

	public function assertStart(): bool {
		return ($this->acceptStart() and $this->canUpdate());
	}

	public function hasFeature(string $feature): bool {

		$this->expects(['features']);

		return in_array($feature, $this['features'], TRUE);

	}

	/**
	 * L'ouverture des commandes de l'AMAP, en jours avant la distribution, en ce qu'elle borne les
	 * contrats en commande par date : seulement boutique en ligne allumée, qui ouvre à cette heure. La
	 * grille d'un contrat prend les commandes dès que la date existe
	 * (`SubscriptionDistributionProductLib::getClosed()` ne lit pas l'ouverture) : boutique éteinte,
	 * l'ouverture n'ouvre rien, et une borne retiendrait le producteur au nom d'une fenêtre que
	 * personne ne voit s'ouvrir. `NULL` quand rien ne borne, comme une ouverture vide.
	 */
	public function getOrderStartDaysBound(): ?int {

		if($this->empty() or $this->hasFeature('shop') === FALSE) {
			return NULL;
		}

		$this->expects(['orderStartDays']);

		return $this['orderStartDays'];

	}

	/** L'ouverture des commandes précède-t-elle cette fin : un jour plus tôt, ou le même jour à une heure plus tôt. */
	public function isOrderStartBefore(int $orderEndDays, string $orderEndTime): bool {

		$this->expects(['orderStartDays', 'orderStartTime']);

		if($this['orderStartDays'] !== $orderEndDays) {
			return ($this['orderStartDays'] > $orderEndDays);
		}

		// Le schéma `time` admet HH:MM et HH:MM:SS, qui ne se comparent pas en chaîne.
		return (substr($this['orderStartTime'], 0, 5) < substr($orderEndTime, 0, 5));

	}

	/**
	 * La boutique en ligne sert-elle : sur l'AMAP qui l'a allumée, et toujours sur une configuration
	 * vide, celle d'une structure qui n'est pas une AMAP, comme le producteur d'un rattachement sans
	 * AMAP, qui vend sur sa propre boutique.
	 */
	public function hasShop(): bool {
		return ($this->empty() or $this->hasFeature('shop'));
	}

	/**
	 * L'adhérent a-t-il une charte à lire : allumée, et rédigée. C'est ce que lit tout ce qui la
	 * propose, la case de la souscription et du formulaire, l'onglet de Mon espace et sa page publique.
	 */
	public function hasCharter(): bool {

		return ($this->hasFeature('charter') and $this->isCharterWritten());

	}

	/**
	 * Une charte est rédigée dès qu'elle a un texte ou un PDF : beaucoup de collectifs n'ont que celle
	 * de leur réseau, en PDF. Ce que l'écran de rédaction et ses gardes jugent, la charte allumée ou non.
	 */
	public function isCharterWritten(): bool {

		$this->expects(['charter', 'charterFile']);

		return (
			$this['charter'] !== NULL or
			$this['charterFile'] !== NULL
		);

	}

	/**
	 * Les permanences que la charte demande à chaque adhérent, NULL quand rien n'en demande : sans
	 * permanences, ou charte éteinte. Le nombre reste sur la ligne, rendu au rallumage. Le bilan, la
	 * fiche de l'adhérent et « Mes permanences » le lisent ici, jamais sur la colonne.
	 */
	public function getDutiesRequired(): ?int {

		$this->expects(['dutiesRequired']);

		if($this->hasFeature('duties') === FALSE or $this->hasFeature('charter') === FALSE) {
			return NULL;
		}

		return $this['dutiesRequired'];

	}

	/** L'AMAP demande une cotisation dès qu'elle a un tarif. */
	public function hasMembershipPrice(): bool {

		$this->expects(['cMembershipPrice']);

		return $this['cMembershipPrice']->notEmpty();

	}

	/**
	 * La cotisation accepte-t-elle un moyen que le bureau pose à la main sur une vente : c'est la
	 * seule écriture de « Changer le moyen de règlement », que la vente refuse sur un autre moyen
	 * (`PaymentTransactionLib::updateNotPaidMethod()`). Les moyens sont ceux que
	 * `MembershipLib::fillCollection()` a posés.
	 */
	public function hasMethodManual(): bool {

		$this->expects(['cMethodAccepted']);

		return $this['cMethodAccepted']->contains(fn(\payment\Method $eMethod) => $eMethod->acceptManualUpdate());

	}

	/** Le foyer a-t-il quelque chose à régler : un tarif au moins n'est pas gratuit. */
	public function hasMembershipPricePaid(): bool {

		$this->expects(['membershipPriceTo']);

		return (
			$this['membershipPriceTo'] !== NULL and
			$this['membershipPriceTo'] > 0.0
		);

	}

	/**
	 * La demande d'adhésion porte-t-elle un moyen de règlement : le formulaire le propose et la
	 * réception l'exige sur cette seule réponse. Un tarif gratuit parmi des payants ne l'écarte pas,
	 * le moyen se demande avant que le foyer ait choisi son tarif.
	 */
	public function asksMembershipMethod(): bool {

		$this->expects(['cMethodAccepted']);

		return (
			$this->hasMembershipPricePaid() and
			$this['cMethodAccepted']->notEmpty()
		);

	}

	/** Le virement est-il parmi les moyens acceptés. */
	public function acceptsMembershipTransfer(): bool {

		$this->expects(['membershipMethods', 'eMethodTransfer']);

		return $this->acceptsMembershipMethod($this['eMethodTransfer']);

	}

	/**
	 * La cotisation se vire-t-elle par ce moyen : c'est le virement, l'AMAP l'accepte, et un IBAN dit
	 * où virer. Le libellé n'est exigé que tant que le virement est proposé (`properties()`) : un IBAN
	 * gardé après le retrait du virement ferait écrire un libellé vide devant le nom. L'accueil et le
	 * rappel de l'adhérent en décident tous deux ici.
	 */
	public function acceptsMembershipTransferBy(\payment\Method $eMethod): bool {

		$this->expects(['membershipMethods', 'membershipIban']);

		return (
			$eMethod['fqn'] === \payment\MethodLib::TRANSFER and
			$this->acceptsMembershipMethod($eMethod) and
			$this['membershipIban'] !== NULL
		);

	}

	/**
	 * L'IBAN et le libellé se demandent-ils : sans tarif, rien ne se règle, et la page replie les
	 * réglages du règlement.
	 */
	public function asksMembershipTransfer(): bool {
		return ($this->hasMembershipPrice() and $this->acceptsMembershipTransfer());
	}

	/** L'ordre du chèque se demande-t-il, à la même condition que l'IBAN pour le virement. */
	public function asksMembershipCheck(): bool {
		return ($this->hasMembershipPrice() and $this->acceptsMembershipCheck());
	}

	/** Le chèque est-il parmi les moyens acceptés. */
	public function acceptsMembershipCheck(): bool {

		$this->expects(['membershipMethods', 'eMethodCheck']);

		return $this->acceptsMembershipMethod($this['eMethodCheck']);

	}

	private function acceptsMembershipMethod(\payment\Method $eMethod): bool {

		return (
			$eMethod->notEmpty() and
			in_array($eMethod['id'], $this['membershipMethods'], TRUE)
		);

	}

	/**
	 * Les champs facultatifs que le formulaire public demande vraiment : ceux que le collectif a ouverts,
	 * sans la charte quand elle est éteinte ou n'a ni texte ni PDF. Un collectif a pu allumer
	 * l'interrupteur avant que la charte ne s'écrive, et la case renverrait alors à un texte qui
	 * n'existe pas. Le champ reste dans `formFields`, et la case revient avec la charte.
	 */
	public function getFormFieldsAsked(): array {

		$this->expects(['formFields']);

		if($this->hasCharter()) {
			return $this['formFields'];
		}

		return array_values(array_diff($this['formFields'], [MembershipRequest::FIELD_CHARTER]));

	}

	/**
	 * Le jour de la semaine (1 = lundi, ISO) où tombe une borne de la fenêtre, pour dire en clair
	 * « 7 jours avant, le jeudi à ». `$bound` vaut `orderStart` ou `orderEnd`. NULL tant que le jour de
	 * distribution ou le nombre de jours manque.
	 */
	public function getOrderWeekday(string $bound): ?int {

		$this->expects([$bound.'Days']);

		return $this->getWeekdayBefore($this[$bound.'Days']);

	}

	/**
	 * Le jour de la semaine (1 = lundi, ISO) qui tombe `$daysBefore` jours avant la distribution, pour
	 * nommer le jour d'un délai réglé sur un contrat. NULL tant que le jour de distribution ou le
	 * délai manque.
	 */
	public function getWeekdayBefore(?int $daysBefore): ?int {

		$this->expects(['day']);

		if($this['day'] === NULL or $daysBefore === NULL) {
			return NULL;
		}

		return \shop\DateLib::getWeekdayBefore(Configuration::WEEKDAYS[$this['day']], $daysBefore);

	}

	/**
	 * L'heure, en HH:MM, où l'AMAP ferme les commandes, la fin de journée quand elle n'en règle pas :
	 * celle qu'un contrat sans date annonce (`DistributionLib::getOrderEndTime()`), et le plafond
	 * d'une fermeture à 0 jour (`ContractUi::getOrderDeadlineText()`).
	 */
	public function getOrderEndTime(): string {

		$this->expects(['orderEndTime']);

		return ($this['orderEndTime'] === NULL) ? '23:59' : substr($this['orderEndTime'], 0, 5);

	}

	/**
	 * Le dernier jour où un adhérent peut s'inscrire à un poste de cette distribution, et s'en retirer.
	 * Sans délai réglé, c'est le jour de la distribution : `Duty::acceptWrite()` ferme le lendemain.
	 */
	public function getSignupDeadline(string $deliveryDate): string {

		$this->expects(['dutySignupDays']);

		if($this['dutySignupDays'] === NULL) {
			return $deliveryDate;
		}

		return new \DateTimeImmutable($deliveryDate)->modify('-'.$this['dutySignupDays'].' days')->format('Y-m-d');

	}

	/**
	 * Le collectif a-t-il atteint sa capacité, le nombre de foyers étant compté par l'appelant.
	 *
	 * Une capacité nulle vaut « aucune capacité déclarée » et non « zéro place » : le collectif
	 * n'est alors jamais complet. Le seuil est l'égalité, 62 foyers pour 62 places étant complet.
	 * Le prédicat informe et ne conditionne rien : sa place n'est pas dans un `accept*`, qui
	 * refuserait le geste au lieu de le peser, le bureau devant rester libre d'accepter au delà.
	 */
	public function isCollectiveFull(int $customers): bool {

		$this->expects(['formCapacity']);

		if($this['formCapacity'] === NULL) {
			return FALSE;
		}

		return ($customers >= $this['formCapacity']);

	}

	/**
	 * Le collectif a-t-il dépassé sa capacité, le nombre de foyers étant compté par l'appelant.
	 *
	 * `isCollectiveFull()` est une égalité ou plus : il ne sépare pas le collectif qui atteint sa
	 * capacité de celui qui l'a dépassée, et le bureau peut dépasser puisque rien ne l'en empêche.
	 * Devant la personne qui décide, « est complet, 13 foyers pour 12 places » est en dessous de la
	 * vérité.
	 */
	public function isCollectiveOverCapacity(int $customers): bool {

		$this->expects(['formCapacity']);

		if($this['formCapacity'] === NULL) {
			return FALSE;
		}

		return ($customers > $this['formCapacity']);

	}

	/** Le guichet de l'adhérent est-il encore ouvert sur cette distribution. Le dernier jour en fait partie. */
	public function isSignupOpen(string $deliveryDate): bool {

		return (\Clock::date() <= $this->getSignupDeadline($deliveryDate));

	}

	public static function properties(\PropertyList $l): void {

		// L'AMAP choisit son jour de distribution en naissant (`ConfigurationLib::buildForStructure()`).
		// Les AMAP nées avant ce choix n'en ont pas, et Paramètres les laisse enregistrer sans lui.
		$l->property('day')
			->required(fn(\PropertyList $l): bool => $l->for === 'create');

		// Les points désignables sont ceux de l'AMAP, posés par la page (`cPoint`) : un droit pèse
		// l'acteur, jamais la légitimité de ce qui est posté. Vide ne se choisit pas, le point par défaut
		// se remplace par un autre et ne s'efface pas.
		$l->property('pointDefault')
			->addAfterCheck('owned', function(\shop\Point $ePoint): bool {

				$this->expects(['cPoint']);

				return (
					$ePoint->notEmpty() and
					$this['cPoint']->contains(fn(\shop\Point $ePointAmap) => $ePointAmap->is($ePoint))
				);

			});

		// L'interrupteur poste une clé (`feature`) et son nouvel état (`value`), jamais la liste :
		// l'étape la recompose à partir de la ligne, avant le cast `array` du json.
		$l->property('features')
			->replaceArgument(fn() => 'feature')
			->addBeforeCast('toggle', function(mixed &$value, \PropertyList $l): bool {

				$this->expects(['features']);

				$state = $l->input['value'] ?? NULL;

				if(
					in_array($value, Configuration::FEATURES, TRUE) === FALSE or
					in_array($state, ['0', '1'], TRUE) === FALSE
				) {
					return FALSE;
				}

				$features = array_diff($this['features'], [$value]);

				if($state === '1') {
					$features[] = $value;
				}

				// L'intersection part de la déclaration : son ordre est gardé, et une clé
				// retirée de `FEATURES` depuis l'écriture de la ligne disparaît.
				$value = array_values(array_intersect(Configuration::FEATURES, $features));

				return TRUE;

			});

		// Même forme que `features`, sans état : une étape remise ne revient que par
		// `ConfigurationLib::resumeStart()`, qui les ramène toutes. La ligne d'où l'étape recompose est
		// celle que `ConfigurationLib::postponeStart()` relit sous verrou.
		$l->property('startPostponed')
			->replaceArgument(fn() => 'step')
			->addBeforeCast('postpone', function(mixed &$value): bool {

				$this->expects(['startPostponed']);

				if(in_array($value, Configuration::START_POSTPONABLE, TRUE) === FALSE) {
					return FALSE;
				}

				$value = array_values(array_intersect(Configuration::START_POSTPONABLE, [...$this['startPostponed'], $value]));

				return TRUE;

			});

		// Même forme que `features` : une clé (`field`) et son nouvel état, jamais la liste. La ligne
		// d'où l'étape recompose est celle que `ConfigurationLib::updateFormField()` relit sous verrou.
		$l->property('formFields')
			->replaceArgument(fn() => 'field')
			->addBeforeCast('toggle', function(mixed &$value, \PropertyList $l): bool {

				$this->expects(['formFields']);

				$state = $l->input['value'] ?? NULL;

				if(
					in_array($value, MembershipRequest::FIELDS, TRUE) === FALSE or
					in_array($state, ['0', '1'], TRUE) === FALSE
				) {
					return FALSE;
				}

				$input = array_fill_keys($this['formFields'], 1);
				$input[$value] = (int)$state;

				$value = ConfigurationLib::prepareFormFields($input);

				return TRUE;

			})
			->addAfterCheck('charter', function(array $formFields): bool {

				$this->expects(['charter', 'charterFile']);

				return (
					in_array(MembershipRequest::FIELD_CHARTER, $formFields, TRUE) === FALSE or
					$this->isCharterWritten()
				);

			});

		// Le pendant de l'étape `charter` de `formFields` : sans lui, la charte vidée sous l'interrupteur
		// allumé ramènerait l'état que l'interrupteur refuse. Le PDF joint suffit à la charte, le texte
		// se vide donc à côté de lui.
		$l->property('charter')
			->addAfterCheck('required', function(?string $charter): bool {

				$this->expects(['formFields', 'charterFile']);

				return (
					$charter !== NULL or
					$this['charterFile'] !== NULL or
					in_array(MembershipRequest::FIELD_CHARTER, $this['formFields'], TRUE) === FALSE
				);

			});

		// Une AMAP a toujours sa fenêtre de commande : elle la reçoit en naissant
		// (`ConfigurationLib::createForStructure()`), et le bureau la déplace sans la vider, sans quoi la
		// pose des dates n'aurait plus de bornes à recopier.
		$l->property('orderStartDays')
			->required()
			// Une ouverture plus tardive que la fermeture d'un contrat en commande par date ne lui
			// laisserait aucun moment pour commander : elle est refusée en nommant les contrats qu'elle
			// fermerait (`ContractLib::getClosedByOpening()`), posés sur l'élément pour le message. Seule
			// une ouverture raccourcie peut en fermer un, une ouverture gardée ou allongée n'est pas
			// jugée. `build()` juge la valeur postée avant de la porter sur l'élément, qui rend donc
			// l'ouverture enregistrée. Un producteur qui allonge son délai au même instant n'est pas
			// verrouillé : l'état qui en sort est celui d'un contrat déjà fermé, qui bute à son prochain
			// enregistrement (`Contract::orderDelay.beforeStart`). La boutique en ligne rallumée mène au
			// même état sans être refusée, pour la même raison : éteinte, l'ouverture ne bornait aucun
			// délai (`getOrderStartDaysBound()`), et le contrat qu'elle ferme en se rallumant bute de même
			// à son prochain enregistrement, quand le bureau a déjà la fenêtre pour la rouvrir.
			->addAfterCheck('contractClosed', function(int $orderStartDays): bool {

				// Sans boutique en ligne, l'ouverture ne ferme aucun contrat (`getOrderStartDaysBound()`).
				if($this->exists() === FALSE or $this->hasFeature('shop') === FALSE) {
					return TRUE;
				}

				$this->expects(['orderStartDays']);

				if($this['orderStartDays'] !== NULL and $orderStartDays >= $this['orderStartDays']) {
					return TRUE;
				}

				$this['cContractClosed'] = ContractLib::getClosedByOpening($this, $orderStartDays);

				return $this['cContractClosed']->empty();

			});

		$l->property('orderStartTime')->required();

		$l->property('orderEndDays')
			->required()
			// Boutique éteinte, le panneau ne poste que la fin (`ConfigurationLib::getPropertiesWindowPanel()`),
			// et l'ouverture recule d'un jour derrière elle quand la fin la rejoint
			// (`ConfigurationLib::prepareOrderStart()`) : la fin du dernier jour que le schéma admet ne
			// laisserait pas ce jour à l'ouverture.
			->addAfterCheck('opening', function(int $orderEndDays, \PropertyList $l): bool {

				if($l->hasProperty('orderStartDays')) {
					return TRUE;
				}

				return ($orderEndDays < Configuration::model()->getPropertyRange('orderStartDays')[1]);

			});

		$l->property('orderEndTime')
			->required()
			->addAfterCheck('consistency', function(string $orderEndTime, \PropertyList $l): bool {

				// La fin postée seule ne se compare à rien : l'ouverture la suit (étape `opening` de
				// `orderEndDays`).
				if($l->hasProperty('orderStartDays') === FALSE) {
					return TRUE;
				}

				// ⚠️ skipIfInvalid() d'abord : une borne refusée, vide comprise, n'est pas construite, et
				// expectsBuilt() ajouterait sinon un faux « incohérent » à son refus. Puis un expectsBuilt()
				// par propriété : sur un tableau, il ne lève que si aucune n'est construite.
				$l->skipIfInvalid(['orderStartDays', 'orderStartTime', 'orderEndDays']);

				$l->expectsBuilt('orderStartDays');
				$l->expectsBuilt('orderStartTime');
				$l->expectsBuilt('orderEndDays');

				return $this->isOrderStartBefore($this['orderEndDays'], $orderEndTime);

			});

		$l->property('membershipRenewDate')
			->addAfterCast('reset', function(?string &$membershipRenewDate, \PropertyList $l): bool {

				$l->skipIfInvalid(['membershipRenewAt']);
				$l->expectsBuilt('membershipRenewAt');

				if($this['membershipRenewAt'] !== Configuration::FIXED_DATE) {
					$membershipRenewDate = NULL;
				}

				return TRUE;

			})
			->addAfterCheck('missing', function(?string $membershipRenewDate): bool {
				return ($this['membershipRenewAt'] !== Configuration::FIXED_DATE or $membershipRenewDate !== NULL);
			});

		// Même normalisation que `Contract::paymentMethods`, et pour la même raison : les cases postent des
		// chaînes, et `FormUi::checkboxes()` compare en strict la valeur retenue à celle de l'option.
		$l->property('membershipMethods')
			->addAfterCast('integers', function(array &$methods): bool {

				foreach($methods as $key => $method) {
					if(is_string($method) and ctype_digit($method)) {
						$methods[$key] = (int)$method;
					}
				}

				$methods = array_values($methods);

				return TRUE;

			})
			->addAfterCheck('available', function(array $methods): bool {

				// Les moyens que l'AMAP encaisse, réduits par le Lib : la cotisation ne peut pas proposer un
				// règlement que le collectif ne reçoit pas.
				$this->expects(['cPaymentMethodAvailable']);

				foreach($methods as $method) {
					if($this['cPaymentMethodAvailable']->offsetExists($method) === FALSE) {
						return FALSE;
					}
				}

				return TRUE;

			});

		// L'IBAN et le libellé sont masqués sans le virement, ou sans aucun tarif, et gardent alors ce
		// qui est posté : ils ne sont exigés qu'avec un tarif et le virement. Les deux étapes lisent
		// les moyens construits juste avant eux, et les tarifs que la page a posés sur l'élément.
		$l->property('membershipIban')
			->addAfterCast('normalize', function(?string &$iban): bool {

				if($iban !== NULL) {
					$iban = mb_strtoupper(preg_replace('/\s+/', '', $iban));
				}

				return TRUE;

			})
			->addAfterCheck('required', function(?string $iban, \PropertyList $l): bool {

				$l->skipIfInvalid(['membershipMethods']);
				$l->expectsBuilt('membershipMethods');

				return ($iban !== NULL or $this->asksMembershipTransfer() === FALSE);

			});

		$l->property('membershipTransferLabel')
			->addAfterCheck('required', function(?string $label, \PropertyList $l): bool {

				$l->skipIfInvalid(['membershipMethods']);
				$l->expectsBuilt('membershipMethods');

				return ($label !== NULL or $this->asksMembershipTransfer() === FALSE);

			});

		// Le délai est masqué quand la relance est coupée : vidé puis masqué, il ferait refuser
		// l'enregistrement sur un champ que l'AMAP ne voit plus. Il garde alors sa valeur, retrouvée
		// si la relance se rallume.
		$l->property('emailMembershipDays')
			->addAfterCast('kept', function(?int &$emailMembershipDays, \PropertyList $l): bool {

				$l->skipIfInvalid(['emailMembership']);
				$l->expectsBuilt('emailMembership');

				if($this['emailMembership'] === FALSE and $emailMembershipDays === NULL) {
					$emailMembershipDays = $this['emailMembershipDays'];
				}

				return TRUE;

			});

	}

}
?>
