<?php
namespace account;

/**
 * La tête de la page des opérations bancaires, sur la forme de celle d'un cahier de caisse (`\cash\HeaderUi`) : le
 * titre, puis la fiche du compte en bloc à boules et ses gestes en disques, les gestes rares dans « Plus d'actions ».
 */
Class HeaderUi {

	/**
	 * @param \bank\BankAccount $eBankAccountCurrent vide quand la liste mêle les opérations de plusieurs comptes
	 */
	public function getHeader(\bank\BankAccount $eBankAccountCurrent, \Collection $cBankAccount, bool $canImport, bool $isStart, string $search = ''): string {

		$eStructure = \structure\Structure::getConnected();

		$help = $eStructure->canManageAccounting() ? \learning\HelpUi::getButton(\learning\HelpUi::url('banque-importer'), blank: TRUE) : '';

		if($cBankAccount->empty()) {
			return \main\DesignUi::getPageHeader(s("Comptes bancaires"), tools: $help);
		}

		$create = '';

		// Un compte sans opération ouvre sur la bande, qui porte le même import : un seul geste par écran.
		if($canImport and $isStart === FALSE) {
			$create = \main\DesignUi::getCreateButton(new \bank\ImportUi()->getDepositUrl($eStructure, $eBankAccountCurrent, 'operations'), s("Importer un relevé"), 'file-earmark-plus');
		}

		// La banque du compte se lit dans sa fiche (`getRecord()`), sous le titre de la rubrique
		return \main\DesignUi::getPageHeader(
			s("Banque"),
			context: $eBankAccountCurrent->empty() ? s("Tous les comptes") : '',
			tools: $help,
			create: $create,
			search: $search
		);

	}

	/**
	 * La fiche du compte en bloc à boules, ses gestes en disques à côté. La liste qui mêle tous les comptes n'a pas
	 * de fiche : ses disques restent seuls. Le nom du compte et son solde sont dans son onglet (`getAccountTabs()`) :
	 * la fiche ne les redit que lorsque la structure n'a qu'un compte, et donc pas d'onglet.
	 */
	public function getRecord(\bank\BankAccount $eBankAccount, bool $hasTabs, bool $hasDownload, bool $hasAnnotations): string {

		$eStructure = \structure\Structure::getConnected();

		$actions = $this->getActions($eStructure, $eBankAccount, $hasTabs, $hasDownload, $hasAnnotations);

		if($eBankAccount->empty()) {
			return ($actions === '') ? '' : '<div class="mb-2">'.$actions.'</div>';
		}

		$hasEnableBanking = $eStructure->conf(\structure\Feature::class)['hasEnableBanking'];

		$items = '';

		// Avec plusieurs comptes, le nom du compte est déjà dans son onglet
		$name = ($hasTabs === FALSE) ? encode(new \bank\BankAccountUi()->getName($eBankAccount)) : NULL;

		if($eBankAccount['aspspName'] !== NULL) {
			$items .= \main\DesignUi::getRecordItem(s("Banque"), encode($eBankAccount['aspspName']).($name !== NULL ? ' · '.$name : ''));
		} else if($name !== NULL) {
			$items .= \main\DesignUi::getRecordItem(s("Compte"), $name);
		}

		$iban = $eBankAccount['iban'] ?? $eBankAccount['enableBankingIban'];

		if($iban !== NULL) {
			$items .= \main\DesignUi::getRecordItem(s("Numéro de compte"), encode(\bank\BankAccountUi::getIbanMasked($iban)));
		}

		// Avec plusieurs comptes, le solde est déjà sous le nom de l'onglet
		if($hasTabs === FALSE and $hasEnableBanking and $eBankAccount['enableBankingBalance'] !== NULL) {
			$items .= \main\DesignUi::getRecordItem(s("Solde"), '<span class="util-record-lead">'.\util\TextUi::money($eBankAccount['enableBankingBalance']).'</span>');
		}

		// Un compte déposé par relevé, sans banque, numéro ni solde connus, n'a rien à dire dans une fiche : ses gestes
		// restent seuls
		if($items === '') {
			return '<div class="mb-2">'.$actions.'</div>';
		}

		return \main\DesignUi::getLayoutAside(\main\DesignUi::getRecord('<ul class="util-record-list">'.$items.'</ul>', fit: 'wide'), $actions, 'md', attributes: ['class' => 'mb-2']);

	}

	/**
	 * Les gestes de la page : le relevé en PDF, le paramétrage du compte, puis les gestes rares dans « Plus d'actions »,
	 * qui reprend ce que portait la roue du titre, la bascule des annotations comprise.
	 */
	protected function getActions(\structure\Structure $eStructure, \bank\BankAccount $eBankAccount, bool $hasTabs, bool $hasDownload, bool $hasAnnotations): string {

		$canUpdate = ($eBankAccount->notEmpty() and $eBankAccount->canUpdate());

		$actions = '';

		if($hasDownload) {
			$actions .= \main\DesignUi::getDiscLink(s("Télécharger un relevé"), 'download', ['href' => new \bank\StatementUi()->getUrl($eStructure, $eBankAccount)]);
		}

		if($canUpdate) {
			$actions .= \main\DesignUi::getDiscLink(s("Paramétrer le compte"), 'gear', ['href' => \structure\StructureUi::urlConnected('/bank/account:update', $eStructure).'&id='.$eBankAccount['id']]);
		}

		$actions .= \main\DesignUi::getDiscMore($this->getMoreItems($eStructure, $eBankAccount, $hasTabs, $canUpdate, $hasAnnotations), $canUpdate ? $this->getMoreDanger($eStructure, $eBankAccount) : '');

		if($actions === '') {
			return '';
		}

		return '<div class="util-record-actions util-discs">'.$actions.'</div>';

	}

	protected function getMoreItems(\structure\Structure $eStructure, \bank\BankAccount $eBankAccount, bool $hasTabs, bool $canUpdate, bool $hasAnnotations): string {

		$items = '';

		if($hasAnnotations) {
			$items .= new \bank\AnnotationUi()->getToggle();
		}

		// La date de la dernière mise à jour se lit sous « Actualiser », seule quand le geste n'est pas offert
		$update = $this->getUpdate($eStructure, $eBankAccount);

		if($this->acceptRefresh($eStructure, $eBankAccount)) {

			$items .= '<a data-ajax="'.\bank\AggregatorUi::url($eStructure, \bank\AggregatorUi::REFRESH).'" post-id="'.$eBankAccount['id'].'" class="dropdown-item" data-waiter="'.s("Actualisation en cours...").'">';
				$items .= '<div class="util-item-label">'.s("Actualiser").'</div>';
				if($update !== NULL) {
					$items .= '<div class="util-item-more">'.$update.'</div>';
				}
			$items .= '</a>';

		} else if($update !== NULL) {
			$items .= '<div class="dropdown-block">'.$update.'</div>';
		}

		if($canUpdate) {

			if($eStructure->conf(\structure\Feature::class)['hasEnableBanking'] === FALSE) {
				$label = s("Voir les imports de relevés");
			} else {
				$label = s("Voir les imports");
			}

			$items .= '<a href="'.\structure\StructureUi::urlConnected('/banque/imports', $eStructure).'&id='.$eBankAccount['id'].'" class="dropdown-item">'.$label.'</a>';

			if($eBankAccount->acceptReactivate()) {
				$items .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/bank/account:doUpdateStatus', $eStructure).'" post-id="'.$eBankAccount['id'].'" post-status="'.\bank\BankAccount::ACTIVE.'" class="dropdown-item">'.s("Réactiver le compte bancaire").'</a>';
			}

		}

		// Avec plusieurs comptes, la création d'un autre compte est l'onglet « + » (`getAccountTabs()`)
		if($hasTabs === FALSE and new \bank\BankAccount()->canCreate()) {
			$items .= '<a href="'.\structure\StructureUi::urlConnected('/bank/account:create', $eStructure).'" class="dropdown-item">'.s("Nouveau compte bancaire").'</a>';
		}

		return $items;

	}

	/**
	 * La dernière mise à jour d'un compte relié à sa banque, celle de son solde, NULL pour un compte qui ne l'est pas.
	 */
	private function getUpdate(\structure\Structure $eStructure, \bank\BankAccount $eBankAccount): ?string {

		if(
			$eStructure->conf(\structure\Feature::class)['hasEnableBanking'] === FALSE or
			$eBankAccount->empty() or
			$eBankAccount['enableBankingSessionId'] === NULL
		) {
			return NULL;
		}

		if($eBankAccount['enableBankingBalanceLastUpdate'] === NULL) {
			return s("Pas de mise à jour récente");
		}

		return s("Mis à jour le {date}", ['date' => \util\DateUi::numeric($eBankAccount['enableBankingBalanceLastUpdate'], \util\DateUi::DATE_HOUR_MINUTE)]);

	}

	// L'actualisation par la banque, offerte à qui peut modifier un compte relié et actif
	protected function acceptRefresh(\structure\Structure $eStructure, \bank\BankAccount $eBankAccount): bool {

		return (
			$eBankAccount->notEmpty() and
			$eBankAccount->canUpdate() and
			\bank\AggregatorUi::url($eStructure, \bank\AggregatorUi::REFRESH) !== NULL and
			$eStructure->conf(\structure\Feature::class)['hasEnableBanking'] and
			$eBankAccount->acceptRefreshEnableBanking()
		);

	}

	/**
	 * La suppression du compte quand elle est possible, sa désactivation sinon : un compte dont les opérations sont
	 * passées en écriture ou rapprochées ne se supprime pas.
	 */
	protected function getMoreDanger(\structure\Structure $eStructure, \bank\BankAccount $eBankAccount): string {

		if($eBankAccount->acceptReactivate() or $eBankAccount->canDelete() === FALSE) {
			return '';
		}

		if($eBankAccount->acceptDelete()) {
			return '<a data-ajax="'.\structure\StructureUi::urlConnected('/bank/account:doDelete', $eStructure).'" post-id="'.$eBankAccount['id'].'" class="dropdown-item" data-confirm="'.s("Voulez-vous réellement supprimer de manière irréversible ce compte bancaire ?").'">'.s("Supprimer le compte bancaire").'</a>';
		}

		if($eBankAccount->acceptDeactivate() === FALSE) {
			return '';
		}

		$confirm = ($eBankAccount['enableBankingAccountId'] !== NULL) ?
			s("Vous ne pourrez plus importer de relevé dans ce compte, et sa connexion à la banque sera coupée. Ses opérations restent visibles et se rapprochent comme avant. Continuer ?") :
			s("Vous ne pourrez plus importer de relevé dans ce compte. Ses opérations restent visibles et se rapprochent comme avant. Continuer ?");

		return '<a data-ajax="'.\structure\StructureUi::urlConnected('/bank/account:doUpdateStatus', $eStructure).'" post-id="'.$eBankAccount['id'].'" post-status="'.\bank\BankAccount::INACTIVE.'" class="dropdown-item" data-confirm="'.$confirm.'">'.s("Désactiver le compte bancaire").'</a>';

	}

	/**
	 * Les onglets des comptes, quand la structure en a plusieurs : le nom du compte, sa banque étant dans la fiche, et
	 * sous lui le solde que la banque a donné, ou « Ancien compte » pour un compte désactivé, rangé après les comptes
	 * actifs comme dans le choix du compte qui était dans la tête. La liste qui mêle tous les comptes n'en choisit aucun.
	 * Un dernier onglet « + » ouvre l'ajout d'un compte.
	 */
	public function getAccountTabs(\bank\BankAccount $eBankAccountCurrent, \Collection $cBankAccount): string {

		if($cBankAccount->count() < 2) {
			return '';
		}

		$eStructure = \structure\Structure::getConnected();

		$h = '';

		foreach($cBankAccount as $eBankAccount) {

			$selected = ($eBankAccountCurrent->notEmpty() and $eBankAccount->is($eBankAccountCurrent));

			if($eStructure->conf(\structure\Feature::class)['hasEnableBanking'] and $eBankAccount['enableBankingBalance'] !== NULL) {
				$detail = s("Solde {value}", \util\TextUi::money($eBankAccount['enableBankingBalance']));
			} else if($eBankAccount['status'] === \bank\BankAccount::INACTIVE) {
				$detail = s("Ancien compte");
			} else {
				$detail = '';
			}

			$h .= '<a href="'.\structure\StructureUi::urlBankOperations($eStructure).'?bankAccount='.$eBankAccount['id'].'" class="tab-item'.($selected ? ' selected' : '').'">';
				$h .= '<div>';
					$h .= '<span class="tab-item-name"><span class="bank-account-tab-name">'.encode(new \bank\BankAccountUi()->getName($eBankAccount)).'</span></span>';
					if($detail !== '') {
						$h .= '<span class="tab-item-detail">'.$detail.'</span>';
					}
				$h .= '</div>';
			$h .= '</a>';

		}

		if(new \bank\BankAccount()->canCreate()) {
			$h .= '<a href="'.\structure\StructureUi::urlConnected('/bank/account:create', $eStructure).'" class="tab-item">'.\Asset::icon('plus-lg').'</a>';
		}

		return \main\DesignUi::getPageTabs($h, attributes: ['id' => 'bank-account-tabs'], fold: TRUE);

	}
}
