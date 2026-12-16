<?php
namespace bank;

class BankAccountUi {

	public function getName(BankAccount $eBankAccount): string {

		if($eBankAccount->empty()) {
			return s("Compte");
		}

		if($eBankAccount['description']) {
			return $eBankAccount['description'];
		}

		return s("Compte bancaire {value}", $eBankAccount['id']);

	}

	/** La banque du compte, que la connexion bancaire nomme ; à défaut, le nom du compte. */
	public function getBankName(BankAccount $eBankAccount): string {
		return $eBankAccount['aspspName'] ?? $this->getName($eBankAccount);
	}

	/**
	 * Une opération bancaire ne devient une écriture que sur le compte comptable de sa banque : le livre
	 * journal nomme chaque compte actif qui n'en a pas encore.
	 */
	public function getAccountNumberMissing(\structure\Structure $eStructure, \Collection $cBankAccount): string {

		if($cBankAccount->empty()) {
			return '';
		}

		$h = '<div class="util-block-info">';

			$h .= '<p>'.p(
				"Le compte bancaire {account} n'a pas encore de numéro de compte comptable. Indiquez-le pour pouvoir créer des écritures à partir de ses opérations bancaires.",
				"{value} comptes bancaires n'ont pas encore de numéro de compte comptable. Indiquez-le pour pouvoir créer des écritures à partir de leurs opérations bancaires.",
				$cBankAccount->count(),
				['account' => '<b>'.encode($this->getName($cBankAccount->first())).'</b>']
			).'</p>';

			$h .= '<div class="flex-buttons">';

				foreach($cBankAccount as $eBankAccount) {

					$label = ($cBankAccount->count() === 1) ? s("Paramétrer le compte") : s("Paramétrer {value}", encode($this->getName($eBankAccount)));

					$h .= '<a class="btn btn-outline-primary" href="'.\structure\StructureUi::urlConnected('/bank/account:update', $eStructure).'&id='.$eBankAccount['id'].'">'.$label.'</a>';

				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La page des opérations bancaires tant qu'aucun compte n'existe : l'affiche présente la banque et
	 * porte le seul geste qui l'ouvre.
	 */
	public function getStart(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, bool $canCreate): string {

		$content = '<p>'.($eFinancialYear->isCashReceipts() ?
			s("Importez les opérations de votre compte pour voir qui a payé vos factures, et reportez vos recettes et vos dépenses dans votre livre en un clic.") :
			s("Importez les opérations de votre compte pour voir qui a payé vos factures, et passez vos écritures comptables en un clic si vous tenez votre comptabilité sur {siteName}.")).'</p>';

		return \main\DesignUi::getStartPoster(
			title: s("Suivez votre compte bancaire"),
			word: s("compte bancaire"),
			content: $content,
			buttons: $canCreate ? '<a href="'.\structure\StructureUi::urlConnected('/bank/account:create', $eStructure).'" class="btn btn-primary">'.\Asset::icon('plus-circle').' '.s("Ajouter un compte bancaire").'</a>' : ''
		);

	}

	public function create(\structure\Structure $eStructure, BankAccount $eBankAccount, string $origin = '', Import $eImportWaiting = new Import(), bool $tosFeature = FALSE): \Panel {

		$h = '';

		if($eImportWaiting->notEmpty()) {
			$h .= '<div class="util-block-info">';
				$h .= s("Vous avez un import encore en attente (<link>voir</link>)", ['link' => '<a href="'.\structure\StructureUi::urlConnected('/bank/import:update', $eStructure).'&id='.$eImportWaiting['id'].'">']);
			$h .= '</div>';
		}

		$form = new \util\FormUi();

		$manual = $form->openAjax(\structure\StructureUi::urlConnected('/bank/account:doCreate', $eStructure), ['binary' => TRUE]);

			$manual .= $form->hidden('origin', $origin);
			$manual .= $form->dynamicGroups($eBankAccount, $eBankAccount['acceptAccountNumber'] ? ['description*', 'accountNumber'] : ['description*'], [
				'accountNumber' => function(\PropertyDescriber $d) use($eBankAccount) {

					if($eBankAccount['accountNumberProposed'] === NULL) {
						return;
					}

					$d->placeholder = ($eBankAccount['accountNumberProposedOpening'] === NULL) ?
						s("Laissez vide pour utiliser le compte {value}", ['value' => $eBankAccount['accountNumberProposed']]) :
						s("Laissez vide pour utiliser le compte {value} de vos à-nouveaux, {amount}", ['value' => $eBankAccount['accountNumberProposed'], 'amount' => \util\TextUi::money($eBankAccount['accountNumberProposedOpening'])]);

				},
			]);

			$manual .= $form->group(
				s("Relevé bancaire").\util\FormUi::info(s("Facultatif. Si vous en déposez un maintenant, ses opérations sont importées dans la foulée ; sinon vous pourrez le faire depuis vos opérations bancaires.")),
				'<div class="bank-account-ofx">'
					.$form->fileButton('ofx', s("Choisir un relevé PDF ou OFX sur mon ordinateur"), ['accept' => '.pdf,.ofx', 'onchange' => "this.closest('.bank-account-ofx').querySelector('[data-ofx-name]').textContent = this.files.length ? this.files[0].name : '';"])
					.' <span data-ofx-name class="color-muted"></span>'
				.'</div>'
				// Un relevé PDF part à la lecture, un OFX non : la ligne nomme les PDF
				.($tosFeature ? new \user\TosUi()->getFeature(\user\Tos::BANK_STATEMENT) : '')
			);

			$manual .= $form->group(
				content: $form->submit(s("Ajouter le compte bancaire"))
			);

		$manual .= $form->close();

		if($eStructure['canEnableBanking']) {

			// L'origine nomme l'onglet à ouvrir, sauf venue d'un cahier, qui garde l'onglet habituel
			$tab = ($origin === 'register') ? '' : $origin;

			$h .= '<div class="tabs tabs-h" onrender="'.encode('Lime.Tab.restore(this, "connect", "'.$tab.'")').'">';

				$h .= '<div class="tabs-item">';
					$h .= \main\DesignUi::getTabItem('connect', s("Connecter ma banque"));
					$h .= \main\DesignUi::getTabItem('ofx', $eStructure['eFinancialYear']->isCashReceipts() ? s("Déposer un relevé de banque (PDF ou OFX)") : s("Déposer un relevé (PDF ou OFX)"));
				$h .= '</div>';

				$h .= '<div class="tab-panel" data-tab="connect">';
					if($eStructure->acceptRealService() === FALSE) {
						$h .= \structure\StructureUi::getRealServiceInfo(self::getRealServiceRefusal());
					} else if($eStructure->acceptRealAccounting() === FALSE) {
						$h .= self::getTestRefusal();
					} else {
						$h .= '<p>'.s("Récupérez automatiquement vos opérations bancaires en connectant {siteName} avec votre banque.<br/>Les opérations bancaires de votre compte en banque seront mise à jour automatiquement chaque matin sans intervention de votre part.").'</p>';
						$h .= new AggregatorUi()->connectForm($eStructure, $eBankAccount);
					}
				$h .= '</div>';

				$h .= '<div class="tab-panel" data-tab="ofx">';
					$h .= $manual;
				$h .= '</div>';

			$h .= '</div>';

		} else {

			$h .= $manual;

		}

		return new \Panel(
			id: 'panel-bank-account-create',
			title: s("Ajouter un compte bancaire"),
			body: $h,
		);

	}

	public function update(\structure\Structure $eStructure, BankAccount $eBankAccount): \Panel {

		$h = '';

		if($eStructure['hasAggregator'] and $eBankAccount->acceptConnectEnableBanking()) {

			$h .= '<div class="util-block-optional">';
				$h .= '<h3>';
					if(\Clock::date() < BankSetting::ENABLE_BANKING_NEW_MAX_DATE) {
						$h .= ' 🆕 ';
					}
					$h .= s("Connexion de votre compte bancaire sur {siteName}");
				$h .= '</h3>';
				$h .= $this->connection($eStructure, $eBankAccount)->body;
			$h .= '</div>';

		}

		$form = new \util\FormUi();

		$h .= '<h3>'.s("Modifier mon compte").'</h3>';
		$h .= $form->openAjax(\structure\StructureUi::urlConnected('/bank/account:doUpdate', $eStructure));

			$h .= $form->hidden('id', $eBankAccount['id']);
			$properties = $eBankAccount['acceptAccountNumber'] ? ['description*', 'accountNumber'] : ['description*'];

			if($eBankAccount->acceptUpdateIban()) {
				$properties[] = 'iban';
			}

			$h .= $form->dynamicGroups($eBankAccount, $properties, [
				'accountNumber' => function(\PropertyDescriber $d) use($eBankAccount) {

					$infos = [];

					if($eBankAccount['acceptUpdateAccountNumber'] === FALSE) {
						$d->attributes = ['class' => 'disabled', 'disabled' => 'disabled'];
						$infos[] = s("Des écritures de ce compte bancaire sont validées, il n'est plus possible de modifier son numéro de compte comptable.");
					} else if($eBankAccount['operationsMoved'] > 0) {
						$infos[] = p("Votre écriture n'est pas encore validée, elle sera déplacée du compte {account} au compte que vous choisirez, avec son solde de {amount}.", "Vos {value} écritures ne sont pas encore validées, elles seront déplacées du compte {account} au compte que vous choisirez, avec leur solde de {amount}.", $eBankAccount['operationsMoved'], ['account' => encode($eBankAccount['accountNumber']), 'amount' => \util\TextUi::money($eBankAccount['operationsMovedBalance'])]);
					}

					$eLog = $eBankAccount['eLogNumber'];

					if($eLog->notEmpty()) {
						$values = ['before' => encode($eLog['data']['before']), 'after' => encode($eLog['data']['after']), 'date' => \util\DateUi::numeric($eLog['doneAt'], \util\DateUi::DATE), 'value' => \util\TextUi::number($eLog['data']['moved'])];

						$infos[] = ($eLog['data']['moved'] === 0) ?
							s("Le compte {before} est devenu {after} le {date}.", $values) :
							p("Le compte {before} est devenu {after} le {date}, avec son écriture.", "Le compte {before} est devenu {after} le {date}, avec ses {value} écritures.", $eLog['data']['moved'], $values);
					}

					$d->after = self::getAccountNumberAfter($infos);

				},
			]);

			// L'IBAN d'un compte connecté se lit, masqué comme dans le bloc de la connexion, et ne se poste pas
			if($eBankAccount->acceptUpdateIban() === FALSE) {
				$h .= $form->dynamicGroup(new BankAccount(['iban' => self::getIbanMasked($eBankAccount['enableBankingIban'])]), 'iban', function(\PropertyDescriber $d) {
					$d->attributes = ['class' => 'disabled', 'disabled' => 'disabled'];
				});
			}

			$h .= $form->group(
				content: $form->submit(s("Modifier le compte bancaire"))
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-bank-account-update',
			title: s("Modifier un compte bancaire"),
			body: $h,
		);

	}

	public function connect(\structure\Structure $eStructure, BankAccount $eBankAccount): \Panel {

		return new \Panel(
			id: 'panel-bank-account-connect',
			title: s("Connecter mon compte bancaire").(\Clock::date() < BankSetting::ENABLE_BANKING_NEW_MAX_DATE ? ' 🆕 ' : ''),
			body: $this->connection($eStructure, $eBankAccount)->body,
		);

	}

	public static function getRealServiceRefusal(): string {
		return s("Une structure de formation ne se connecte pas à une banque.");
	}

	public static function getTestRefusal(): string {

		$h = '<div class="util-block-info mb-0">';
			$h .= '<p>'.s("Une structure de test ne se connecte pas à une banque.").'</p>';
		$h .= '</div>';

		return $h;

	}

	public function connection(\structure\Structure $eStructure, BankAccount $eBankAccount): \Panel {

		$h = '';

		if(
			$eBankAccount['enableBankingAccountId'] and
			$eBankAccount['isEnableBankingAccessValid']
		) {

			$h .= \main\DesignUi::getCallout('info', s("La connexion à votre compte en banque est actuellement activée.<br/>Les opérations bancaires de votre compte en banque sont mises à jour chaque matin sur {siteName}."));

			$h .= '<div class="util-block stick-xs">';
				$h .= '<dl class="util-presentation util-presentation-2">';
					$h .= '<dt>'.s("Banque").'</dt>';
					$h .= '<dd>'.encode($eBankAccount['aspspName']).'</dd>';
					$h .= '<dt>'.s("IBAN").'</dt>';
					$h .= '<dd>'.(($eBankAccount['enableBankingIban'] === NULL) ? '' : encode(self::getIbanMasked($eBankAccount['enableBankingIban']))).'</dd>';
					$h .= '<dt>'.s("Accès valide jusqu'au").'</dt>';
					$h .= '<dd>'.\util\DateUi::numeric($eBankAccount['enableBankingAccessValidUntil'], \util\DateUi::DATE_HOUR_MINUTE).'</dd>';
				$h .= '</dl>';
			$h .= '</div>';

			$h .= new AggregatorUi()->changeForm($eStructure, $eBankAccount);

		} else if($eBankAccount['enableBankingAccountId']) {

			$h .= '<div class="util-block-info">';
				$h .= \Asset::icon('arrow-repeat', ['class' => 'util-block-icon']);
				$h .= '<div class="util-block-info-text">';
					$h .= '<div class="util-block-info-title">'.s("La connexion à votre compte bancaire est à renouveler.").'</div>';
					$h .= '<div class="util-block-info-help">'.s("Votre banque limite l'accès accordé dans le temps : la connexion se renouvelle périodiquement, et en quelques clics, la synchronisation de vos opérations bancaires reprend aussitôt.").'</div>';
				$h .= '</div>';
			$h .= '</div>';

			$h .= '<div class="util-block stick-xs">';
				$h .= '<dl class="util-presentation util-presentation-2">';
					$h .= '<dt>'.s("Banque").'</dt>';
					$h .= '<dd>'.encode($eBankAccount['aspspName']).'</dd>';
					$h .= '<dt>'.s("IBAN").'</dt>';
					$h .= '<dd>'.(($eBankAccount['enableBankingIban'] === NULL) ? '' : encode(self::getIbanMasked($eBankAccount['enableBankingIban']))).'</dd>';
				$h .= '</dl>';
			$h .= '</div>';

			$h .= new AggregatorUi()->connectForm($eStructure, $eBankAccount);

		} else if($eStructure->acceptRealService() === FALSE) {

			$h .= \structure\StructureUi::getRealServiceInfo(self::getRealServiceRefusal());

		} else if($eStructure->acceptRealAccounting() === FALSE) {

			$h .= self::getTestRefusal();

		} else if($eStructure['canEnableBanking'] === FALSE) {

			$h .= \main\DesignUi::getCallout('warning', s("Vous avez déjà atteint le nombre maximal de comptes en banque connectés !"));

		} else {

			$h .= '<p>'.s("Vous pouvez connecter votre compte bancaire directement sur {siteName} pour ne pas avoir à importer vos relevés bancaires manuellement.").'</p>';

			$h .= new AggregatorUi()->connectForm($eStructure, $eBankAccount);

		}


		return new \Panel(
			id: 'panel-bank-account-connection',
			title: s("Connexion au compte bancaire 🆕"),
			body: $h,
		);

	}

	public function getUnknownName(): string {
		return s("Compte bancaire");
	}

	/**
	 * Le libellé du compte recréé pour une banque (`BankAccountLib::getAccountsRecreated()`) : la nature du compte
	 * dans le plan, puis la banque qui le cite.
	 */
	public static function getAccountDescription(BankAccount $eBankAccount, ?string $parent): string {

		$name = new BankAccountUi()->getName($eBankAccount);

		if($parent === NULL) {
			return $name;
		}

		return s("{account} {bankAccount}", [
			'account' => $parent,
			'bankAccount' => $name,
		]);

	}

	public function query(\PropertyDescriber $d): void {

		$d->prepend = \Asset::icon('bank');
		$d->field = 'autocomplete';

		$d->placeholder ??= s("Compte bancaire...");

		$d->autocompleteUrl = \structure\StructureUi::urlConnected('/bank/account:query');
		$d->autocompleteResults = fn(BankAccount $e) => self::getAutocomplete($e);

	}

	public static function getAutocomplete(BankAccount $eBankAccount): array {

		$details = [];

		if($eBankAccount['aspspName'] !== NULL) {
			$details[] = encode($eBankAccount['aspspName']);
		}

		$details[] = ($eBankAccount['iban'] === NULL) ? s("IBAN à saisir") : self::getIban($eBankAccount['iban']);

		$item = '<div>';
			$item .= '<div>'.encode($eBankAccount['description']).'</div>';
			$item .= '<div class="color-muted">'.implode(' · ', $details).'</div>';
		$item .= '</div>';

		return [
			'value' => $eBankAccount['id'],
			'itemHtml' => $item,
			'itemText' => $eBankAccount['description'],
			'iban' => ($eBankAccount['iban'] === NULL) ? NULL : self::getIban($eBankAccount['iban']),
		];

	}

	/**
	 * L'IBAN par groupes de quatre, comme sur un relevé d'identité bancaire.
	 */
	public static function getIban(string $iban): string {
		return implode(' ', str_split($iban, 4));
	}

	/**
	 * L'IBAN tel qu'une liste de comptes le montre : la banque et l'agence, puis les derniers chiffres du compte.
	 */
	public static function getIbanMasked(string $iban): string {

		$groups = str_split($iban, 4);

		return implode(' ', array_slice($groups, 0, 3)).' •••• •••• '.mb_substr($iban, -4);

	}

	/**
	 * Ce que l'accueil d'une connexion dit du compte des à-nouveaux qu'elle a repris : la banque connectée peut ne
	 * pas être celle que la comptabilité précédente tenait sur ce compte (PCG, art. 1215-51).
	 */
	public function getOpeningConnected(\structure\Structure $eStructure, BankAccount $eBankAccount, float $openingBalance): string {

		return '<p>'.s("Ce compte bancaire utilise le compte comptable {account}, dont l'à-nouveau est de {amount}. S'il s'agit d'un autre compte bancaire, changez son numéro dans <link>ses paramètres</link>.", [
			'account' => '<b>'.encode($eBankAccount['accountNumber']).'</b>',
			'amount' => \util\TextUi::money($openingBalance),
			'link' => '<a href="'.\structure\StructureUi::urlConnected('/bank/account:update', $eStructure).'&id='.$eBankAccount['id'].'">',
		]).'</p>';

	}

	// Le panneau de modification ajoute ses informations sous la phrase du champ, dans le même bloc
	private static function getAccountNumberAfter(array $infos = []): string {
		return \util\FormUi::info(implode('<br/>', array_merge([s("Numéro de compte auquel est rattaché ce compte bancaire en comptabilité")], $infos)));
	}

	public static function p(string $property): \PropertyDescriber {

		$d = BankAccount::model()->describer($property, [
			'accountNumber' => s("Numéro de compte comptable"),
			'description' => s("Nom du compte bancaire"),
			'aspspName' => s("Banque"),
			'iban' => s("IBAN du compte"),
			'bic' => s("BIC du compte"),
			'enableBankingImportFrom' => s("Date à partir de laquelle importer les opérations"),
		]);

		switch($property) {

			case 'accountNumber' :

				$d->autocompleteDefault = function(BankAccount $e): \account\Account|\company\GenericAccount {
					if($e['accountNumber'] ?? NULL) {
						return new \account\Account(['class' => $e['accountNumber']])->fetch(\structure\Structure::getConnected());
					}
					return new \account\Account();
				};

				$d->wrapper = 'accountNumber';
				$d->autocompleteBody = ['classPrefix' => \account\AccountSetting::BANK_ACCOUNT_CLASS];
				$d->after = self::getAccountNumberAfter();

				new \account\AccountUi()->query($d, GET('structure', 'structure\Structure'));

				break;

			case 'description' :
				$d->placeholder = s("Crédit Agricole");
				break;

			case 'iban' :
				$d->placeholder = s("FR76 ...");
				$d->attributes = ['autocomplete' => 'off'];
				break;

			case 'aspspName' :
				new AggregatorUi()->queryAspsp($d, GET('structure', 'structure\Structure'));
				break;

			case 'bic' :
				$d->attributes = ['autocomplete' => 'off'];
				break;

			// Le texte de R-21, que la structure atteste pour le compte prélevé par les impôts
			case 'paymentConfirmed' :
				$d->groupLabel = FALSE;
				$d->wrapper = 'paymentConfirmed';
				$d->field = fn(\util\FormUi $form, BankAccount $e) => $form->checkbox('paymentConfirmed', '1', [
					'callbackLabel' => fn($input) => $input.' '.s("Je déclare avoir déclaré ce compte dans mon espace professionnel impots.gouv.fr et avoir remis à ma banque un mandat de prélèvement interentreprises"),
				]);
				break;

		}
		return $d;

	}

}
?>
