<?php
namespace preaccounting;

/**
 * Les comptes manquants des factures de vente, électroniques ou non.
 *
 * Un rang par article, groupé par client avec un `rowspan` et son filet, et l'étape qui disparaît
 * quand tout a un compte.
 *
 * ⚠️ Chaque nature garde la clé qu'elle avait avant la fusion, et ce n'est pas une cohabitation de
 * deux logiques : une facture classique est clé par le libellé seul, une facture électronique par le
 * tiers et le libellé. Aucun rang ne change donc de groupement, et deux rangs de même libellé peuvent
 * se retrouver dans la même liste — le tri les sépare en blocs et la colonne « Client » les distingue.
 *
 * ⚠️ Deux dispositifs des achats n'existent pas ici, et leur absence est une décision, pas un oubli :
 * les marques et leur légende, et la case « seulement ce qui nécessite un paramétrage ». Tous deux vivent
 * de la proposition de compte, que les natures ne rendent que pour un achat (`NatureLib::getCouple()`
 * sort sur `isBuyer() === FALSE`).
 *
 * ⚠️ Où le compte s'écrit ne se voit nulle part, et c'est voulu : la cible dépend de la ligne —
 * l'article vendu quand la facture vient de OTF, la ligne de facture sinon — mais c'est un détail
 * d'implémentation, et la cascade d'écriture reste seule juge.
 *
 * ⚠️ La mesure qui fondait ce silence a été périmée par la fusion, et il faut le savoir avant de s'y
 * appuyer : « aucun écran ne mêle les deux natures » valait le 2026-09-06, quand chaque source avait
 * son écran. Depuis, **cet écran les mêle par construction** — 9 couples (structure, mois) en
 * servent les deux, et 18/2026-08 y montre 21 rangs classiques contre 36 électroniques. Ce que la
 * nature d'une ligne ne doit toujours pas dire, c'est **où le compte atterrira** ; qu'une facture
 * soit électronique, en revanche, est une propriété de la facture, que le produit signale partout
 * ailleurs.
 */
Class SaleAccountUi {

	const BATCH = 'batch-sale-account';

	/** Le mois affiché, que le champ réémet : sans lui l'écriture retomberait sur le début d'exercice. */
	private string $from;

	public function __construct() {
		\Asset::css('preaccounting', 'preaccounting.css');
	}

	public function getMissingAccounts(\structure\Structure $eStructure, \Collection $cLine, string $from): string {

		$this->from = $from;

		// util-overflow et non le palier md : celui-ci impose min-width: 767px à son enfant et fabrique
		// un débordement que le contenu ne demande pas. Même arbitrage qu'aux achats.
		$h = '<div class="util-overflow">';

			$h .= '<table class="tr-bordered sale-accounts" data-batch="#'.self::BATCH.'">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Client").'</th>';
						$h .= '<th><div class="sale-accounts-head">'.$this->getSelectAll($eStructure).s("Article vendu").'</div></th>';
						$h .= '<th>'.s("Vu dans").'</th>';
						// « Montant HT » et non « Montant » : le tableau des opérations, juste en dessous sur
						// le même écran, porte une colonne « Montant » en TTC.
						$h .= '<th class="td-min-content text-end">'.s("Montant HT").'</th>';
						// La colonne reprend son titre depuis qu'elle porte un champ : une colonne de
						// saisie se nomme, là où une colonne qui répétait la même case vide ne le méritait pas.
						$h .= '<th>'.s("Numéro de compte").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				// Un tbody par client : une cellule fusionnée ne traverse pas un tbody, et c'est sa
				// frontière qui porte le filet de groupe. Même forme que journal/ui/Vat.u.php:118.
				// Sur le tiers, qui est ce que la première colonne montre. Les rangs sans tiers — ceux
				// des factures classiques, clés par le seul libellé — partagent la clé 0 et forment un
				// bloc unique, que le tri place en tête pour qu'il soit contigu.
				foreach(ResumeLib::groupConsecutive($cLine, fn($eLine) => $eLine['eThirdParty']->notEmpty() ? $eLine['eThirdParty']['id'] : 0) as $lines) {

					$h .= '<tbody>';

						$rowspan = count($lines);

						foreach($lines as $rank => $eLine) {

							$row = array_key_first($eLine['cLineCouple']->getArrayCopy());

							$h .= '<tr>';

								if($rank === 0) {

									$h .= '<td rowspan="'.$rowspan.'" class="sale-accounts-group">';
										// Un rang de facture classique est clé par le seul libellé : il traverse
										// tous les clients du mois. La cellule le dit dans le registre atténué
										// des énoncés qui tiennent lieu de valeur (`Preaccounting.u.php:813`) ;
										// laissée vide, elle se lirait comme une donnée qui n'a pas chargé.
										$h .= $eLine['eThirdParty']->notEmpty()
											? encode($eLine['eThirdParty']->getInvoiceName())
											: '<span class="color-muted">'.s("Tous les clients").'</span>';
									$h .= '</td>';

								}

								$h .= '<td><label class="sale-accounts-name">'.$this->getSelectRow($eStructure, $eLine).($eLine instanceof \invoicing\Line ? \invoicing\LineUi::getName($eLine['invoicing'], $eLine) : encode($eLine['name'])).'</label></td>';

								$h .= '<td>'.$this->getInvoices($eLine).'</td>';

								$h .= '<td class="td-min-content text-end color-muted">'.\util\TextUi::money($this->getAmount($eLine)).'</td>';

								$h .= '<td id="sale-account-'.$row.'">'.$this->getAccountField($eStructure, $eLine, $row).'</td>';

							$h .= '</tr>';

						}

					$h .= '</tbody>';

				}

			$h .= '</table>';

		$h .= '</div>';

		// Une barre flottante pour un seul rang n'a rien à grouper : la case du rang fait déjà le
		// geste. 27 instances du cahier et 27 des factures sont dans ce cas.
		if($cLine->count() > 1 and $eStructure['eFinancialYear']->acceptAccountingWrite()) {
			$h .= $this->getBatch($eStructure);
		}

		return $h;

	}

	private function getSelectAll(\structure\Structure $eStructure): string {

		if($eStructure->canManageAccounting() === FALSE or $eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
			return '';
		}

		return new \util\FormUi()->inputCheckbox(NULL, '1', [
			'class' => 'batch-all sale-accounts-check',
			'onclick' => 'Preaccounting.toggleSaleAccounts(this)',
		]);

	}

	private function getSelectRow(\structure\Structure $eStructure, \Element $eLine): string {

		if($eStructure->canManageAccounting() === FALSE or $eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
			return '';
		}

		// La valeur est un couple du rang : le serveur retrouve le rang par lui sur la liste qu'il relit.
		// La clé et non l'identifiant, celle-ci portant la nature du couple.
		return new \util\FormUi()->inputCheckbox('batch[]', array_key_first($eLine['cLineCouple']->getArrayCopy()), [
			'data-batch' => 'sale-account',
			'class' => 'sale-accounts-check',
			'oninput' => 'Preaccounting.changeSaleAccounts(this)',
		]);

	}

	/**
	 * La portée du geste au-delà de ce que l'écran montre, et rien d'autre.
	 *
	 * ⚠️ Seule l'écriture sur un produit déborde la sélection : elle servira les ventes que le mois
	 * affiché ne contient pas. Une écriture sur l'article ou sur la ligne ne va pas plus loin que ce
	 * qui vient d'être coché, donc elle n'a rien à annoncer et n'annonce rien du tout.
	 *
	 * Même registre et même composant que la phrase jumelle de l'écran des achats
	 * (`Purchase.u.php:120`).
	 */
	public function getScopeText(int $products): string {

		if($products === 0) {
			return '';
		}

		return p(
			"Ce numéro de compte sera utilisé pour les prochaines ventes de ce produit.",
			"Ce numéro de compte sera utilisé pour les prochaines ventes de ces {value} produits.",
			$products
		);

	}

	public function updateAccounts(\structure\Structure $eStructure, \Collection $cRow, int $products, int $invoices, string $from): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/preaccounting/sale:doUpdateAccount', $eStructure));

			foreach($cRow as $eRow) {
				foreach($eRow['cLineCouple'] as $coupleKey => $eLine) {
					$h .= $form->hidden('lines[]', $coupleKey);
				}
			}

			$h .= $form->hidden('from', $from);

			$scope = $this->getScopeText($products);

			if($scope !== '') {
				$h .= \main\DesignUi::getCallout('info', $scope);
			}

			$h .= $form->group(
				s("Numéro de compte"),
				$this->getAccountAutocomplete($form, $eStructure)
			);

			$h .= $form->submit(s("Enregistrer"));

		$h .= $form->close();

		// ⚠️ Des libellés distincts, jamais `$cRow->count()` : un rang classique est un libellé, un
		// rang électronique un couple client + libellé, donc un même libellé peut occuper plusieurs
		// rangs : « Haricot vert » en occupe deux sur une structure en 2026-08, où compter les rangs annonçait
		// 21 articles pour 20. C'est une correction du décompte, pas un changement de libellé : le
		// recompter sur les rangs le referait mentir.
		//
		// Posé avant le titre parce que le titre en dépend aussi : les deux énoncés parlent des mêmes
		// articles, et les faire compter séparément les a déjà fait diverger.
		$names = array_unique($cRow->getColumn('name'));

		$title = (count($names) > 1)
			? s("Numéro de compte des articles sélectionnés")
			: s("Numéro de compte de l'article sélectionné");

		// Le nom seul quand il n'y en a qu'un : « Courgette AB · 2 factures » dit plus que « 1 article ».
		$subtitle = (count($names) > 1)
			? p("{value} article", "{value} articles", count($names))
			: encode(first($names));

		// Les factures et non les objets d'écriture : ceux-ci nomment la plomberie, que cet écran a
		// décidé de ne montrer nulle part, et le mot « ligne de facture » était faux pour un rang
		// classique, dont les objets sont des articles vendus. Une facture est le même mot des deux
		// côtés, et le décompte ne dépend pas de la façon dont les rangs sont découpés.
		$subtitle .= ' · '.p("{value} facture", "{value} factures", $invoices);

		return new \Panel(
			id: 'panel-sale-account',
			title: $title,
			subTitle: '<span class="sale-accounts-panel-subtitle">'.$subtitle.'</span>',
			body: $h
		);

	}

	public function updateCashAccounts(\structure\Structure $eStructure, \Collection $cItem, array $names, int $products, \cash\Register $eRegister, string $from): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/preaccounting/sale:doUpdateCashAccount', $eStructure));

			foreach($names as $name) {
				$h .= $form->hidden('ids[]', $name);
			}

			$h .= $form->hidden('register', $eRegister['id']);
			$h .= $form->hidden('from', $from);

			$scope = $this->getScopeText($products);

			if($scope !== '') {
				$h .= \main\DesignUi::getCallout('info', $scope);
			}

			$h .= $form->group(
				s("Numéro de compte"),
				$this->getAccountAutocomplete($form, $eStructure)
			);

			$h .= $form->submit(s("Enregistrer"));

		$h .= $form->close();

		$title = (count($names) > 1)
			? s("Numéro de compte des articles sélectionnés")
			: s("Numéro de compte de l'article sélectionné");

		// Le libellé seul quand il n'y en a qu'un, et toujours le nombre d'articles écrits : sur un
		// marché, un libellé en recouvre des centaines, et le geste ne doit pas le taire.
		$subtitle = (count($names) > 1)
			? p("{value} libellé", "{value} libellés", count($names))
			: encode($names[0]);

		$subtitle .= ' · '.p("{value} article vendu", "{value} articles vendus", $cItem->count());

		return new \Panel(
			id: 'panel-sale-account',
			title: $title,
			subTitle: '<span class="sale-accounts-panel-subtitle">'.$subtitle.'</span>',
			body: $h
		);

	}

	public function updateWalletAccount(\structure\Structure $eStructure, \payment\Wallet $eWallet): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/preaccounting/sale:doUpdateWalletAccount', $eStructure));

			$h .= $form->hidden('id', $eWallet);
			$h .= $form->dynamicGroup($eWallet, 'accountNumber');
			$h .= $form->submit(s("Enregistrer"));

		$h .= $form->close();

		$subtitle = encode($eWallet['customer']->getName());
		$subtitle .= ' · '.\util\DateUi::numeric($eWallet->getReferenceDate());
		$subtitle .= ' · '.\util\TextUi::money($eWallet['amount']);

		return new \Panel(
			id: 'panel-sale-account',
			title: \payment\WalletUi::getText($eWallet['source']),
			subTitle: '<span class="sale-accounts-panel-subtitle">'.$subtitle.'</span>',
			body: $h
		);

	}

	/**
	 * Le champ de compte, construit une seule fois pour la ligne et pour le panneau de la sélection :
	 * deux constructions divergeraient à la première règle nouvelle, et la première est déjà arrivée.
	 *
	 * ⚠️ `classPrefix` et `strictOrPrefix` plutôt que la liste des classes permises : le premier ouvre
	 * la liste sur les seuls comptes de vente, le second laisse retrouver un compte d'une autre classe
	 * en tapant son numéro **entier**. Mesuré sur `account:query` : à vide la liste commence à 70,
	 * `601` rend 601, `60` et `6` ne rendent rien de la classe 6. C'est un défaut de recherche, pas un
	 * filtre — et le serveur reste la référence de ce qui est accepté.
	 *
	 * ⚠️ `inline` ajoute « le choix vaut envoi » : le champ visible est l'étiquette de
	 * l'autocomplétion, pas la valeur, et choisir dans la liste n'y lève aucun `change` — c'est le
	 * composant qui émet. Il passe par `autocompleteSelect` et non par `data-autocomplete-select` à
	 * « submit », parce que ce mode-là envoie aussi bien un choix qu'un effacement : la croix appelle
	 * `AutocompleteField.empty()`, qui applique une valeur vide par le même chemin
	 * (`form.js:1052-1064`). C'est l'événement qui porte la distinction, dans `detail.value`.
	 * Le panneau, lui, a son bouton.
	 */
	private function getAccountAutocomplete(\util\FormUi $form, \structure\Structure $eStructure, bool $inline = FALSE, ?string $accountNumber = NULL, \account\Account $eAccount = new \account\Account(), bool $removable = FALSE): string {

		return $form->dynamicField(
			new \product\Product(['structure' => $eStructure, 'privateAccountNumber' => $accountNumber, 'privateAccount' => $eAccount]),
			'privateAccountNumber',
			function($d) use ($inline, $removable) {

				$d->label = NULL;
				// Court, parce qu'il n'est jamais rendu en entier : mesuré « Commencez à s… » sur les
				// 37 rangs sous 1 200 px. Un texte tronqué au tiers ne dit rien.
				$d->placeholder = s("Numéro de compte…");
				// ⚠️ L'avertissement du describer se rend en dur dans la cellule, et le tableau en
				// porterait autant que de rangs. Il a sa place sur la fiche produit.
				$d->after = NULL;

				$d->autocompleteBody = [
					'classPrefix' => \account\AccountSetting::PRODUCT_ACCOUNT_CLASS,
					'strictOrPrefix' => TRUE,
					'breakdown' => \account\SaleBreakdownLib::SEARCH_SALE,
				];

				if($inline) {
					$d->attributes['data-preaccounting-account'] = $removable ? 'removable' : 'inline';
				}

			}
		);

	}

	private function getBatch(\structure\Structure $eStructure): string {

		if($eStructure->canManageAccounting() === FALSE) {
			return '';
		}

		$url = \structure\StructureUi::urlConnected('/preaccounting/sale:updateAccounts', $eStructure).'&from='.$this->from;

		$menu = '<a data-ajax="'.$url.'"';
			$menu .= ' data-ajax-method="get" data-batch-test="sale-account" data-batch-always="get"';
			$menu .= ' class="batch-item">';
			$menu .= \Asset::icon('journal-text').'<span>'.s("Numéro de compte").'</span>';
		$menu .= '</a>';

		return \util\BatchUi::group(
			self::BATCH, $menu,
			title: s("Pour les articles sélectionnés"),
			hide: 'Preaccounting.hideSaleAccounts("#'.self::BATCH.'")'
		);

	}

	/**
	 * D'où le rang vient. Le rendu est partagé par les cinq colonnes (`PreaccountingUi::getReferents()`)
	 * : un seul nom impose un seul comportement, sans quoi « Vu dans » dirait trois choses selon
	 * l'écran.
	 */
	private function getInvoices(\Element $eLine): string {

		return new PreaccountingUi()->getReferents($eLine['cReferent']);

	}

	/** Le montant du rang et non de la ligne : c'est ce que le geste couvre. */
	private function getAmount(\Element $eLine): float {

		return array_sum($eLine['cLineCouple']->getColumn('netPriceExcludingVat'));

	}

	/**
	 * Le compte du rang, saisi sur place.
	 *
	 * ⚠️ Le champ est le même sur tous les rangs alors que la cible ne l'est pas : le compte atterrit
	 * sur le produit, sur l'article ou sur la ligne de facture selon ce que la ligne recouvre, et le
	 * serveur en décide. L'utilisateur pose un compte sur un article vendu ; où la valeur se range ne
	 * le regarde pas.
	 *
	 */
	private function getAccountField(\structure\Structure $eStructure, \Element $eLine, string $row): string {

		// Les gestes de cet écran valident canManageAccounting, alors que la page s'ouvre sur
		// canObserveAccounting : sans cette garde, un rôle en lecture voit un champ que l'action
		// refusera. ⚠️ Et l'état de l'exercice avec le droit, par la **même méthode** que la route qui
		// écrit : l'écran annonçait « consultables en lecture seulement » et posait trois champs dont
		// le POST aboutissait pour de bon (constaté en base le 2026-09-08, exercice
		// 2025 clos). Une seule méthode pour les deux couches : en écrire deux les ferait diverger.
		if($eStructure->canManageAccounting() === FALSE or $eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
			return '';
		}

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/preaccounting/sale:doChooseAccount', $eStructure), [
			'class' => 'sale-accounts-field',
		]);

			$h .= $form->hidden('row', $row);

			// Toutes les lignes du rang et pas seulement celle qu'il porte : un rang vaut jusqu'à seize
			// lignes de facture, et n'en écrire qu'une laisserait le mois bloqué.
			foreach($eLine['cLineCouple'] as $coupleKey => $eLineCouple) {
				$h .= $form->hidden('lines[]', $coupleKey);
			}

			$h .= $form->hidden('from', $this->from);

			$h .= $this->getAccountAutocomplete($form, $eStructure, inline: TRUE);

		$h .= $form->close();

		return $h;

	}

	/**
	 * Le champ d'un rang qui vient de recevoir son compte, pour le corriger.
	 *
	 * Vidé, il retire le compte de ces mêmes cibles, et le rang retourne en attente.
	 *
	 * ⚠️ Il porte les cibles que le choix a écrites et non plus les lignes du rang : celui-ci est sorti de
	 * la liste relue, et la cascade n'écrirait plus au même étage (`SaleAccountLib::getTargetsByKeys()`).
	 */
	public function getAccountCorrection(\structure\Structure $eStructure, string $row, array $targets, ?string $accountNumber, \account\Account $eAccount, string $from): string {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/preaccounting/sale:doChooseAccount', $eStructure), [
			'class' => 'sale-accounts-field',
		]);

			$h .= $form->hidden('row', $row);
			$h .= $form->hidden('correction', TRUE);

			foreach(array_keys($targets['columns']) as $productKey) {
				$h .= $form->hidden('targetProducts[]', $productKey);
			}

			foreach(array_keys($targets['items']) as $itemId) {
				$h .= $form->hidden('targetItems[]', $itemId);
			}

			foreach(array_keys($targets['lines']) as $lineId) {
				$h .= $form->hidden('targetLines[]', $lineId);
			}

			$h .= $form->hidden('from', $from);

			$h .= $this->getAccountAutocomplete($form, $eStructure, inline: TRUE, accountNumber: $accountNumber, eAccount: $eAccount, removable: TRUE);

		$h .= $form->close();

		return $h;

	}

}
?>
