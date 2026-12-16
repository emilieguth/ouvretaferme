<?php
namespace payment;

/**
 * Stripe UI
 *
 */
class MethodUi {

	public function getManageTitle(\structure\Structure $eStructure): string {

		return \main\DesignUi::getPageHeader(
			s("Modes de règlement"),
			back: \structure\StructureUi::urlSettingsCommercialisation($eStructure),
			create: \main\DesignUi::getCreateButton('/payment/method:create?structure='.$eStructure['id'], s("Nouveau mode de règlement"))
		);

	}

	public function getManage(\structure\Structure $eStructure, ?array $terminalOffer, \Collection $cMethod, \Collection $cCustomer, \Collection $cCustomerGroup): string {

		$h = '';

		if($cMethod->contains(fn($eUnit) => $eUnit['structure']->notEmpty()) === FALSE) {

			$h .= '<div class="util-block-info">';
				$h .= s("Des modes de règlement par défaut sont déjà fournis avec {siteName} et ne peuvent pas être modifiés. Cependant, vous avez la possibilité de créer de nouveaux modes de règlement adaptés à votre contexte de commercialisation.");
			$h .= '</div>';

		}

		// Deux sections : les cartes bancaires, « Carte bancaire » en tête, avec le geste qui en ajoute une, puis les autres
		// modes (décidé le 2026-12-08)
		$cMethodCard = $cMethod->find(fn(Method $eMethod) => $eMethod->isCard());
		$cMethodOther = $cMethod->find(fn(Method $eMethod) => $eMethod->isCard() === FALSE);

		$h .= \main\DesignUi::getTitle('h3', s("Cartes bancaires"), '<a href="/payment/method:createProvider?structure='.$eStructure['id'].'" class="btn btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter un prestataire de carte bancaire").'</a>');

		$h .= $this->getManageTable($eStructure, $terminalOffer, $cMethodCard->sort(fn(Method $e1, Method $e2) => self::getCardRank($e1) <=> self::getCardRank($e2) ?: strcmp($e1['name'], $e2['name'])), $cCustomer, $cCustomerGroup);

		if($cMethodOther->notEmpty()) {

			$h .= \main\DesignUi::getTitle('h3', s("Autres modes de règlement"));

			$h .= $this->getManageTable($eStructure, $terminalOffer, $cMethodOther, $cCustomer, $cCustomerGroup);

		}

		return $h;

	}

	/** « Carte bancaire » ouvre la section, Stripe et SumUp la suivent, puis les cartes de la structure. */
	private static function getCardRank(Method $eMethod): int {

		return match($eMethod['fqn']) {
			MethodLib::CARD => 0,
			MethodLib::ONLINE_CARD => 1,
			MethodLib::SUMUP_CARD => 2,
			default => 3,
		};

	}

	private function getManageTable(\structure\Structure $eStructure, ?array $terminalOffer, \Collection $cMethod, \Collection $cCustomer, \Collection $cCustomerGroup): string {

		$h = '';

		$h .= '<div class="util-overflow-sm">';

			$h .= '<table class="tr-even">';
				$h .= '<thead>';
					$h .= '<tr>';
					$h .= '<th>'.s("Nom").'</th>';
					$h .= '<th></th>';
					$h .= '<th>'.s("Activé").'</th>';
					$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($cMethod as $eMethod) {

						$h .= '<tr>';
							$h .= '<td>';
								// Sur la ligne du nom, pour laisser l'annotation au type de client et aux restrictions
								$h .= self::getNameWithPhone($eMethod);
								$h .= '<div class="util-annotation">';
									if($eMethod['customerType'] !== Method::ALL) {
										$h .= '<span>'.self::p('customerType')->values[$eMethod['customerType']].'</span>';
									}
									$h .= new \selling\CustomerUi()->getRestrictions(
										$cCustomer->find(fn($eCustomer) => in_array($eCustomer['id'], $eMethod['limitCustomers'])),
										$cCustomerGroup->find(fn($eCustomerGroup) => in_array($eCustomerGroup['id'], $eMethod['limitGroups'])),
										fn($list) => '<span>'.s("Uniquement pour {value}", $list).'</span>'
									);
									$h .= new \selling\CustomerUi()->getRestrictions(
										$cCustomer->find(fn($eCustomer) => in_array($eCustomer['id'], $eMethod['excludeCustomers'])),
										$cCustomerGroup->find(fn($eCustomerGroup) => in_array($eCustomerGroup['id'], $eMethod['excludeGroups'])),
										fn($list) => '<span>'.s("Pas pour {value}", $list).'</span>'
									);
									if($eMethod['fqn'] === MethodLib::SUMUP_CARD) {
										$h .= TerminalUi::getMethodOffer($eStructure, $terminalOffer);
									}
								$h .= '</div>';
							$h .= '</td>';
							$h .= '<td class="color-muted">';

							if($eMethod['fqn'] !== NULL) {
								$h .= s("Fourni par défaut");
							} else {
								$h .= s("Personnalisé");
							}

							$h .= '</td>';


							$h .= '<td class="td-min-content">';
							if($eMethod['structure']->empty()) {
								$h .= '-';
							} else if($eMethod['statusUpdatable'] === FALSE) {

								$url = match($eMethod['fqn']) {
									MethodLib::ONLINE_CARD => \structure\StructureUi::urlPaymentStripe($eStructure),
									MethodLib::SUMUP_CARD => \structure\StructureUi::urlPaymentSumup($eStructure),
								};

								if($eMethod['partnerLinked']) {
									$h .= '<a href="'.$url.'" class="btn btn-badge btn-sm badge badge-success">'.s("Compte relié").'</a>';
								} else {
									$h .= '<a href="'.$url.'" class="btn btn-badge btn-sm badge badge-neutral">'.s("Compte non relié").'</a>';
								}

							} else {
								$h .= \util\TextUi::switch([
									'id' => 'method-switch-'.$eMethod['id'],
									'disabled' => $eMethod->canWrite() === FALSE,
									'data-ajax' => $eMethod->canWrite() ? '/payment/method:doUpdateStatus' : NULL,
									'post-id' => $eMethod['id'],
									'post-status' => ($eMethod['status'] === Method::ACTIVE) ? Method::INACTIVE : Method::ACTIVE
								], $eMethod['status'] === Method::ACTIVE);
							}
							$h .= '</td>';

							$h .= '<td class="text-end">';

								$h .= '<a href="/payment/method:update?id='.$eMethod['id'].'" class="btn btn-only-icon btn-color-primary">';
									$h .= \Asset::icon('gear-fill');
								$h .= '</a> ';

								if($eMethod->acceptDelete()) {
									$h .= '<a data-ajax="/payment/method:doDelete" post-id="'.$eMethod['id'].'" class="btn btn-only-icon btn-outline-primary">';
										$h .= \Asset::icon('trash-fill');
									$h .= '</a> ';
								}

							$h .= '</td>';
						$h .= '</tr>';
					}
				$h .= '</tbody>';
			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	public function create(Method $eMethod): \Panel {

		$eMethod->expects(['structure']);

		$form = new \util\FormUi();

		$h = $form->openAjax('/payment/method:doCreate');

		$h .= $form->asteriskInfo();

		$h .= $form->hidden('structure', $eMethod['structure']['id']);
		$h .= $form->dynamicGroups($eMethod, ['name*', 'customerType', 'status']);
		$h .= $form->group(
			content: $form->submit(s("Ajouter"))
		);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-method-create',
			title: s("Ajouter un nouveau mode de règlement"),
			body: $h
		);

	}

	public function createProvider(Method $eMethod): \Panel {

		\Asset::js('payment', 'method.js');

		$eMethod->expects(['structure', 'cardKeysTaken']);

		$form = new \util\FormUi();

		$h = $form->openAjax('/payment/method:doCreateProvider');

		$h .= $form->asteriskInfo();

		$h .= $form->hidden('structure', $eMethod['structure']['id']);
		$h .= $form->dynamicGroups($eMethod, ['cardProvider*', 'cardProviderOther', 'customerType', 'status']);
		$h .= $form->group(
			content: $form->submit(s("Ajouter"))
		);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-method-create-provider',
			title: s("Ajouter un prestataire de carte bancaire"),
			body: $h
		);

	}

	/**
	 * Le nom d'une carte créée par la structure, que son prestataire fait, ou le nom donné à un autre (décidé le
	 * 2026-12-08). Un autre prestataire porte toujours un nom (`Method::cardProviderOther.required`, décidé le 2026-12-09) :
	 * la carte sans prestataire nommé est le cahier « Carte bancaire » fourni par défaut.
	 */
	public static function getProviderName(string $cardProvider, ?string $cardProviderOther): string {

		return s("Carte bancaire par {value}", ($cardProvider === Method::OTHER) ? $cardProviderOther : self::p('cardProvider')->values[$cardProvider]);

	}

	public function update(Method $eMethod): \Panel {

		\Asset::js('payment', 'method.js');

		$form = new \util\FormUi();

		$h = $form->openAjax('/payment/method:doUpdate');

		$h .= $form->hidden('id', $eMethod['id']);

		if($eMethod['cardProvider'] !== NULL) {
			$h .= $form->dynamicGroups($eMethod, ['cardProvider', 'cardProviderOther']);
		} else if($eMethod['fqn'] === NULL) {
			$h .= $form->dynamicGroup($eMethod, 'name');
		}

		if($eMethod['fqn'] === MethodLib::WERO) {
			$h .= $form->dynamicGroup($eMethod, 'phone');
		}

		if($eMethod->acceptCustomerTypeUpdate()) {
			$h .= $form->dynamicGroup($eMethod, 'customerType');
		}

		if($eMethod['statusUpdatable']) {
			$h .= $form->dynamicGroup($eMethod, 'status');
		}

		if($eMethod->acceptRestrictions()) {

			$h .= '<br/>';
			$h .= '<h3>'.\Asset::icon('person-circle').'  '.s("Autorisations et interdictions à certains clients").'</h3>';

			$h .= \main\DesignUi::getCallout('info', s("Les autorisations et interdictions de modes de règlement ne s'appliquent que sur les boutiques en ligne que vous avez créées. Vous pouvez laisser ces champs vides si vous souhaitez que ce mode de règlement soit accessible à tous vos clients."));

			$h .= '<div class="util-block">';

				$h .= $form->group(
					s("Autoriser uniquement les commandes avec ce mode de règlement à :"),
					new \selling\CustomerUi()->getLimitFields($form, $eMethod)
				);

				$h .= $form->group(
					s("Interdire les commandes avec ce mode de règlement à :"),
					new \selling\CustomerUi()->getExcludeFields($form, $eMethod)
				);

			$h .= '</div>';

		}

		$h .= $form->group(
			content: $form->submit(s("Enregistrer"))
		);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-method-update',
			title: s("Modifier le mode de règlement"),
			body: $h
		);

	}

	public static function getCashRegisterText(): string {
		return s("Caisse enregistreuse");
	}

	public static function getOnlineCardText(): string {

		return s("Stripe");

	}

	public static function getName(\payment\Method $eMethod): ?string {

		if($eMethod->empty()) {
			return NULL;
		}

		$eMethod->expects(['fqn', 'name']);

		if($eMethod['fqn'] === \payment\MethodLib::ONLINE_CARD) {
			return \payment\MethodUi::getOnlineCardText();
		}

		return encode($eMethod['name']);

	}

	/**
	 * Le nom du mode au fil d'une phrase (« réglé par chèque »), d'où son initiale en minuscule. Un mode fourni porte un
	 * nom commun que la structure ne renomme pas (`MethodLib::getPropertiesUpdate()`), sauf les deux marques, Stripe pour
	 * la carte en ligne et Wero. Le nom d'un mode créé par la structure est saisi librement : un premier mot qui porte une
	 * autre capitale (« CB », « PayPal ») est un sigle ou une marque, et garde la sienne.
	 */
	public static function getNameInSentence(Method $eMethod): ?string {

		$name = self::getName($eMethod);

		if($name === NULL or in_array($eMethod['fqn'], [MethodLib::ONLINE_CARD, MethodLib::WERO], TRUE)) {
			return $name;
		}

		if($eMethod['fqn'] !== NULL) {
			return mb_lcfirst($name);
		}

		return preg_match('/^\p{Lu}\p{Ll}*(\s|$)/u', $name) ? mb_lcfirst($name) : $name;

	}

	/**
	 * Le nom du mode suivi de son numéro Wero, « Wero · 06 12 34 56 78 », là où la structure choisit le mode ou le lit : le
	 * vendeur dicte le numéro au client sans aller le chercher ailleurs.
	 */
	public static function getNameWithPhone(Method $eMethod): string {

		$h = encode($eMethod['name']);
		$phone = self::getPhone($eMethod);

		if($phone !== NULL) {
			$h .= ' · '.$phone;
		}

		return $h;

	}

	/**
	 * Le numéro auquel le client règle par Wero, prêt à afficher, NULL sur tout autre mode et sur un Wero sans numéro.
	 */
	public static function getPhone(Method $eMethod): ?string {

		$eMethod->expects(['fqn']);

		if($eMethod['fqn'] !== MethodLib::WERO) {
			return NULL;
		}

		$eMethod->expects(['phone']);

		if($eMethod['phone'] === NULL) {
			return NULL;
		}

		return encode($eMethod['phone']);

	}

	/**
	 * L'icône d'un mode de règlement, la même partout où il paraît : à la caisse, dans sa case, et dans la recherche
	 * des ventes, devant son nom. Toutes sont d'une même famille, un objet de face, sans flèche qui se lirait
	 * « recharger ». Un mode créé par la structure, sans `fqn`, prend celle d'un règlement quelconque. Le `match` n'a
	 * pas de bras par défaut : `fqn` ne prend que les constantes de MethodLib ou NULL, ni le web ni l'API ne l'écrivant,
	 * et un mode fourni ajouté sans son icône doit échouer ici plutôt que prendre celle d'un autre.
	 */
	public static function getIcon(Method $eMethod): string {

		return match($eMethod['fqn']) {
			MethodLib::CASH => 'cash',
			MethodLib::CARD, MethodLib::SUMUP_CARD, MethodLib::ONLINE_CARD => 'credit-card',
			MethodLib::CHECK => 'card-text',
			MethodLib::TRANSFER => 'bank',
			MethodLib::WERO => 'phone',
			MethodLib::DIRECT_DEBIT => 'calendar-check',
			MethodLib::BILL_EXCHANGE, MethodLib::WALLET, NULL => 'wallet2',
		};

	}

	public static function getValuesByCustomer(\Collection $cMethod, \selling\Customer $eCustomer): array {

		$values = [];

		foreach($cMethod as $eMethod) {

			if($eMethod->acceptCustomer($eCustomer) === FALSE) {
				continue;
			}

			$values[] = [
				'value' => $eMethod['id'],
				'attributes' => [
					'data-fqn' => $eMethod['fqn']
				],
				'label' => $eMethod['name']
			];
		}

		return $values;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Method::model()->describer($property, [
			'name' => s("Nom du mode de règlement"),
			'cardProvider' => s("Prestataire"),
			'cardProviderOther' => s("Nom du prestataire"),
			'phone' => s("Numéro de téléphone Wero"),
			'customerType' => s("Clients"),
			'status' => s("Statut"),
		]);

		switch($property) {

			case 'cardProvider' :
				$d->values = [
					Method::SQUARE => 'Square',
					Method::ZETTLE => 'Zettle',
					Method::MYPOS => 'myPOS',
					Method::UP2PAY => 'Up2Pay',
					Method::VIVA => 'Viva',
					Method::OTHER => s("Autre"),
				];
				// Un prestataire que la structure a déjà se grise : le serveur le refuse (`Method::cardProvider.duplicate`).
				// « Autre » reste ouvert, chacun se distinguant par son nom (`Method::cardProviderOther.duplicate`)
				$d->field = function(\util\FormUi $form, Method $e) use($d) {

					$taken = fn(string $cardProvider) => (
						$cardProvider !== Method::OTHER and
						in_array($cardProvider, $e['cardKeysTaken'], TRUE)
					);

					return $form->select('cardProvider', array_map(fn(string $cardProvider) => [
						'value' => $cardProvider,
						'label' => $taken($cardProvider) ? s("{value}, déjà ajouté", $d->values[$cardProvider]) : $d->values[$cardProvider],
						'attributes' => $taken($cardProvider) ? ['disabled' => 'disabled'] : [],
					], MethodLib::PROVIDERS), $e['cardProvider']);

				};
				break;

			case 'cardProviderOther' :
				$d->group = fn(Method $e) => ($e['cardProvider'] === Method::OTHER) ? [] : ['class' => 'hide'];
				break;

			case 'phone' :
				$d->prepend = \Asset::icon('telephone');
				break;

			case 'customerType' :
				$d->values = [
					Method::ALL => s("Particuliers et professionnels"),
					Method::PRIVATE => s("Particuliers seulement"),
					Method::PRO => s("Professionnels seulement"),
				];
				break;

			case 'status' :
				$d->values = [
					Method::ACTIVE => s("Activé"),
					Method::INACTIVE => s("Désactivé"),
				];
				$d->field = 'switch';
				$d->attributes = [
					'labelOn' => $d->values[Method::ACTIVE],
					'labelOff' => $d->values[Method::INACTIVE],
					'valueOn' => Method::ACTIVE,
					'valueOff' => Method::INACTIVE,
				];
				break;

			case 'limitCustomers' :
				\selling\CustomerUi::getLimitAutocomplete($d, FALSE);
				break;

			case 'excludeCustomers' :
				\selling\CustomerUi::getExcludeAutocomplete($d, FALSE);
				break;

			case 'limitGroups' :
				\selling\CustomerGroupUi::getLimitAutocomplete($d, FALSE);
				break;

			case 'excludeGroups' :
				\selling\CustomerGroupUi::getExcludeAutocomplete($d, FALSE);
				break;

		}

		return $d;
	}

}
