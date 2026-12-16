<?php
namespace financialYear;

/**
 * Le point « accrual » de l'onglet Écritures de la clôture : les factures non parvenues et les
 * factures à établir que la clôture propose (bout 39b de l'étude de l'engagement), les écritures
 * qu'elle en tire (39c), et depuis le bout 39e le choix de l'utilisateur, une case par ligne et une
 * ligne de saisie pour ce qu'aucune pièce n'a apporté.
 *
 * Le tableau montre ce que `ClosingAccrualLib::getCandidates()` a trouvé, tel que le point le porte
 * sous `candidates`, et ce que `getCandidatesFromWritten()` a relu du groupe passé sous
 * `manualCandidates`. Tant que l'exercice accepte une écriture, chaque ligne porte une case, les
 * lignes saisies leurs champs. Le TTC d'une ligne saisie est la seule somme faite sur place, pour
 * que la ligne se lise pendant qu'on la remplit. Le bloc, l'écriture et le bouton sont ceux de
 * `ClosingSelectionUi`, partagés avec le point des CCA et PCA.
 *
 * Chaque pièce mène à son écran, comme au point des tiers anciens : la facture électronique, la vente,
 * ou la ligne du cahier de caisse. En lecture, sous 768 px, le tableau garde le tiers, la pièce et le
 * TTC, la période, la livraison ou le règlement passant en annotation sous le tiers. En saisie, sous
 * 992 px, chaque ligne se lit en carte (util-table-stack), comme au point des reports : la case, le
 * tiers et le TTC sur la première rangée, puis la pièce, la période ou le règlement, le HT, la TVA et
 * le compte, dont dépend la case. Une tête de groupe garde sa case, son titre et son montant sur une
 * rangée.
 *
 * Le tableau vit dans une carte de la clôture, qui le fait défiler par `util-overflow` :
 * pas de `stick-sm` ni de `util-overflow-md`, faits pour la pleine largeur, qui sous 768 px prennent
 * la largeur de l'écran et sortent de la carte.
 */
class ClosingAccrualUi extends ClosingSelectionUi {

	public function getBlockId(): string {
		return 'financial-year-accrual';
	}

	protected function getPreviewAction(): string {
		return 'accrualEntry';
	}

	protected function getManualComplete(): array {
		return ['thirdParty', 'document', 'accountNumber', 'amount'];
	}

	protected function getNewCandidatesNotice(int $newCandidates): string {
		return p("Une pièce est apparue depuis l'enregistrement, cochez-la si elle doit être constatée puis cliquez sur « Reprendre les écritures » pour mettre à jour vos écritures.", "{value} pièces sont apparues depuis l'enregistrement, cochez celles qui doivent être constatées puis cliquez sur « Reprendre les écritures » pour mettre à jour vos écritures.", $newCandidates);
	}

	/** Le contenu du point, sous son titre et sa marge : la phrase, le tableau, l'écriture, ou à défaut la marche à suivre au livre journal. */
	public function closeCheckDetail(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $check): string {

		$isEditable = $eFinancialYear->acceptCheck();
		$hasLines = ($check['candidates'] !== [] or $check['manualCandidates'] !== []);
		$hasDeposits = (array_filter($check['candidates'], fn($candidate) => $candidate['source'] === ClosingAccrualLib::SOURCE_PURCHASE_DEPOSIT) !== []);

		$h = $this->getBlockOpening($eStructure, $eFinancialYear, $check);

			if($hasLines or $isEditable) {

				// En trésorerie, l'écran dit quoi cocher : une pièce n'arrive cochée que sur une trace écrite ailleurs, un règlement rapproché
				// de la banque après le dernier jour, la clôture précédente, une TVA déduite, ou pour la reprise d'acomptes, ses acomptes au journal.
				// Sans pièce à cocher, il dit comme à l'engagement ce qu'il a trouvé.
				if($this->isGrouped($check) and $isEditable and $check['candidates'] !== []) {

					// Un acompte se coche sur sa livraison, réglé ou non : la phrase le dit, et la consigne de l'acompte ne le redit pas (`getPurchaseDepositNotice()`)
					$h .= '<p>'.($hasDeposits
						? s("Cochez les factures encore dues au {date}, et l'acompte de chaque commande livrée, réglé ou non. Ne cochez pas une autre facture payée sans règlement saisi dans Ouvretaferme, ou saisissez son règlement.", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)])
						: s("Cochez ce qui était encore dû au {date}. Ne cochez pas une facture payée sans règlement saisi dans Ouvretaferme, ou saisissez son règlement.", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)])
					).'</p>';

				} else {

					$h .= '<p>';
						// Les deux jeux de sources de `ClosingAccrualLib::getCandidates()`. En trésorerie, les pièces encore
						// dues au dernier jour, depuis le premier exercice de la suite en trésorerie (`getCashYearsBefore()`),
						// donc aussi celles des exercices d'avant. À l'engagement, les achats et les ventes de l'exercice
						// sans pièce à son dernier jour, dont les parts d'abonnement livrées, qui n'en ont aucune (`getPasses()`).
						$date = \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE);
						if($eFinancialYear->isCashAccounting()) {
							$h .= $hasLines ? s("Voici les pièces qui étaient encore dues au {date}.", ['date' => $date]) : s("Aucune pièce n'était encore due au {date}.", ['date' => $date]);
						} else {
							$h .= $hasLines ? s("Voici les achats et les ventes de l'exercice restés sans pièce au {date}.", ['date' => $date]) : s("Aucun achat ni aucune vente de l'exercice n'est resté sans pièce au {date}.", ['date' => $date]);
						}
						if($isEditable and $hasLines) {
							$h .= ' '.s("Décochez ce qui ne doit pas être constaté, ajoutez ce qui manque.");
						} else if($isEditable) {
							$h .= ' '.s("Ajoutez ce qui manque.");
						}
					$h .= '</p>';

				}

				$h .= $this->getPreviousNotices($eFinancialYear, $check);
				if($hasDeposits and $isEditable) {
					$h .= $this->getPurchaseDepositNotice($eFinancialYear, $check, isPaidSaid: $this->isGrouped($check));
				}

				$list = $this->isGrouped($check) ? $this->listByGroup($eFinancialYear, $check) : $this->listForClosing($eFinancialYear, $check);

				$h .= '<div class="financial-year-accrual-overflow">';
					$h .= '<div class="util-overflow">'.$list.'</div>';
				$h .= '</div>';

			}

			if($check['isWritten'] or $check['entry'] !== [] or $isEditable) {

				$h .= $this->entryForClosing($eStructure, $eFinancialYear, $check);

			// Une simulation n'a rien à saisir : l'exercice en cours, ces écritures se passeront à sa clôture
			} else if($eFinancialYear->isClosingSimulation() === FALSE) {

				$h .= '<p>'.s("Saisissez-les sur l'exercice à imputer, en utilisant les comptes suivants selon qu'il s'agit d'une FNP ou d'une FAE :").'</p>';

				$h .= '<ul class="financial-year-check-list">';
					$h .= '<li>'.s("Le compte <b>{charge}</b> (au crédit) ou <b>{product}</b> (au débit)", ['charge' => \account\AccountSetting::CHARGE_ACCOUNT_CLASS, 'product' => \account\AccountSetting::PRODUCT_ACCOUNT_CLASS]).'</li>';
					$h .= '<li>'.s("Les comptes de TVA <b>{charge}</b> (au crédit) ou <b>{product}</b> (au débit)", ['charge' => \account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS, 'product' => \account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS]).'</li>';
					$h .= '<li>'.s("Les comptes de contrepartie <b>{charge}</b> (au débit) ou <b>{product}</b> (au crédit)", [
						'charge' => join(', ', [\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS, \account\AccountSetting::EMPLOYEE_TO_PAY_CLASS, \account\AccountSetting::SOCIAL_TO_PAY_CLASS, \account\AccountSetting::TAXES_TO_PAY_CLASS, \account\AccountSetting::INTERESTS_TO_PAY_CLASS]),
						'product' => join(', ', [\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_TO_GET_CLASS, \account\AccountSetting::SOCIAL_TO_GET_CLASS, \account\AccountSetting::TAXES_TO_GET_CLASS, \account\AccountSetting::INTERESTS_TO_GET_CLASS])
					]).'</li>';
				$h .= '</ul>';

				$h .= '<p>'.s("En les ajoutant dans un journal dit « extournable », leur contrepassation vous sera proposée à l'ouverture de l'exercice suivant.").'</p>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Au-dessus du tableau, hors de son défilement à 360 px, ce que la liste ne montre pas des pièces anciennes
	 * (`ClosingAccrualLib::getCandidatesWithExcluded()`) : celles d'un exercice repris d'un fichier FEC, non proposées,
	 * et celles que les à-nouveaux portent déjà, faute d'extourne à l'ouverture. Puis, quand la liste propose une pièce
	 * jamais constatée, ce que la cocher fera au résultat, dès la simulation, avant que l'exercice ne soit terminé.
	 * Chaque paragraphe ne paraît que si son cas existe.
	 */
	protected function getPreviousNotices(FinancialYear $eFinancialYear, array $check): string {

		$excluded = $check['excluded'];
		$opening = \util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE);

		$h = '';

		if($excluded['repriseCount'] > 0) {

			$year = FinancialYearUi::getYear($excluded['eFinancialYearReprise']);
			$values = [
				'year' => $year,
				'amount' => \util\TextUi::money($excluded['repriseAmountIncludingVat']),
				'date' => $opening,
				'supplier' => \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS,
				'customer' => \account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS,
			];

			$families = $excluded['repriseFamilies'];

			if(count($families) > 1) {
				// Une pièce n'a qu'une famille : deux familles font au moins deux pièces
				$text = s("<b>{value} pièces</b> datées de {year}, pour <b>{amount}</b>, ne sont pas proposées, parce que l'exercice {year} a été repris de votre fichier FEC. Vérifiez qu'elles sont dans les soldes des comptes {supplier} et {customer} au {date}, et ajoutez celle qui manque par « <b>Ajouter une dette</b> » ou « <b>Ajouter une créance</b> ».", ['value' => $excluded['repriseCount']] + $values);
			} else if($families[0] === ClosingAccrualLib::FAMILY_SUPPLIER) {
				$text = p("<b>{value} pièce</b> datée de {year}, pour <b>{amount}</b>, n'est pas proposée, parce que l'exercice {year} a été repris de votre fichier FEC. Vérifiez qu'elle est dans le solde du compte {supplier} au {date}, et sinon ajoutez-la par « <b>Ajouter une dette</b> ».", "<b>{value} pièces</b> datées de {year}, pour <b>{amount}</b>, ne sont pas proposées, parce que l'exercice {year} a été repris de votre fichier FEC. Vérifiez qu'elles sont dans le solde du compte {supplier} au {date}, et ajoutez celle qui manque par « <b>Ajouter une dette</b> ».", $excluded['repriseCount'], $values);
			} else {
				$text = p("<b>{value} pièce</b> datée de {year}, pour <b>{amount}</b>, n'est pas proposée, parce que l'exercice {year} a été repris de votre fichier FEC. Vérifiez qu'elle est dans le solde du compte {customer} au {date}, et sinon ajoutez-la par « <b>Ajouter une créance</b> ».", "<b>{value} pièces</b> datées de {year}, pour <b>{amount}</b>, ne sont pas proposées, parce que l'exercice {year} a été repris de votre fichier FEC. Vérifiez qu'elles sont dans le solde du compte {customer} au {date}, et ajoutez celle qui manque par « <b>Ajouter une créance</b> ».", $excluded['repriseCount'], $values);
			}

			$h .= '<p>'.$text.'</p>';

		}

		if($excluded['notReversed']['count'] > 0) {
			$h .= '<p>'.p("<b>{value} pièce</b> datée d'un exercice précédent, pour <b>{amount}</b>, est déjà à votre bilan par les à-nouveaux du {date}. Elle n'est pas reprise.", "<b>{value} pièces</b> datées d'un exercice précédent, pour <b>{amount}</b>, sont déjà à votre bilan par les à-nouveaux du {date}. Elles ne sont pas reprises.", $excluded['notReversed']['count'], ['amount' => \util\TextUi::money($excluded['notReversed']['amountIncludingVat']), 'date' => $opening]).'</p>';
		}

		if($this->isGrouped($check) and $check['groups'][ClosingAccrualLib::GROUP_PREVIOUS]['notAccrued'] > 0) {
			$h .= '<p>'.s("Si vous cochez une pièce pas constatée à la clôture du {date}, sa charge ou son produit entre dans le résultat de {year}. Pour le résultat imposable de {yearPrevious}, votre interlocuteur est le service des impôts des entreprises (SIE).", [
				'date' => \util\DateUi::numeric($excluded['eFinancialYearPrevious']['endDate'], \util\DateUi::DATE),
				'year' => FinancialYearUi::getYear($eFinancialYear),
				'yearPrevious' => FinancialYearUi::getYear($excluded['eFinancialYearPrevious']),
			]).'</p>';
		}

		return $h;

	}

	/**
	 * Le tableau des candidates et des lignes saisies, par famille. Une section « Factures non
	 * parvenues » se montre toujours en saisie, puisqu'on peut toujours y ajouter ; les factures à
	 * établir ne se saisissent pas, une vente non facturée se relit de sa vente, la section n'existe
	 * que si quelque chose l'habite.
	 */
	public function listForClosing(FinancialYear $eFinancialYear, array $check): string {

		$form = new \util\FormUi();
		$isEditable = $eFinancialYear->acceptCheck();

		$families = [
			ClosingAccrualLib::FAMILY_SUPPLIER => s("Factures non parvenues"),
			ClosingAccrualLib::FAMILY_CUSTOMER => s("Factures à établir"),
		];

		$columns = $isEditable ? 8 : 7;
		$hideSmall = $isEditable ? '' : ' hide-sm-down';

		$h = '<div class="mt-1">';

			$h .= '<table class="tr-even tr-hover'.($isEditable ? ' util-table-stack util-table-stack-md-down financial-year-accrual-table' : '').'">';

				$h .= '<thead>';
					$h .= '<tr>';
						if($isEditable) {
							$h .= '<th class="td-checkbox"><label>'.$this->getSelectionAllBox($form, $check).'</label></th>';
						}
						// Sans candidate lue, le tableau ne porte que des lignes de saisie, qui tiennent une écriture
						// sur les deux cellules du tiers et de la pièce : l'entête dit ce que la colonne montre.
						if($check['candidates'] === []) {
							$h .= '<th colspan="2">'.s("Écriture").'</th>';
						} else {
							$h .= '<th>'.s("Tiers").'</th>';
							$h .= '<th>'.s("Pièce").'</th>';
						}
						$h .= '<th class="'.trim($hideSmall).'">'.s("Livré ou période").'</th>';
						$h .= '<th class="text-end'.$hideSmall.'">'.s("HT").'</th>';
						$h .= '<th class="text-end'.$hideSmall.'">'.s("TVA").'</th>';
						$h .= '<th class="text-end">'.s("TTC").'</th>';
						$h .= '<th class="financial-year-accrual-account'.$hideSmall.'">'.s("Compte").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				if($isEditable) {
					$h .= $this->getSelectionAllBody($form, $check);
				}

				$h .= '<tbody>';

				foreach($families as $family => $title) {

					$candidates = array_filter($check['candidates'], fn($candidate) => $candidate['family'] === $family);
					$manualCandidates = array_filter($check['manualCandidates'], fn($candidate) => $candidate['family'] === $family);
					$isSupplier = ($family === ClosingAccrualLib::FAMILY_SUPPLIER);

					if($candidates === [] and $manualCandidates === [] and ($isEditable and $isSupplier) === FALSE) {
						continue;
					}

					$h .= '<tr class="tr-title">';
						$h .= '<td colspan="'.$columns.'">'.$title.'</td>';
					$h .= '</tr>';

					$candidatesDeposit = array_filter($candidates, fn($candidate) => $candidate['source'] === ClosingAccrualLib::SOURCE_PURCHASE_DEPOSIT);

					foreach(array_diff_key($candidates, $candidatesDeposit) as $candidate) {
						$h .= $this->getCandidateRow($form, $candidate, $isEditable);
					}

					foreach($manualCandidates as $candidate) {
						$h .= $isEditable ? $this->getManualRow($check, $candidate['id'], $candidate) : $this->getCandidateRow($form, $candidate, FALSE);
					}

					if($isEditable and $isSupplier) {
						$h .= '<tr id="financial-year-accrual-add">';
							$h .= '<td></td>';
							$h .= '<td colspan="'.($columns - 1).'">';
								$h .= $form->button(s("Ajouter une facture non parvenue"), ['class' => 'btn btn-outline-primary btn-xs', 'onclick' => 'FinancialYearReconciliation.addManual(this)']);
							$h .= '</td>';
						$h .= '</tr>';
					}

					// Les acomptes sous leur titre, après le bouton d'ajout : une ligne saisie s'insère devant lui
					// (`FinancialYearReconciliation.insertManual()`), parmi les factures non parvenues
					if($candidatesDeposit !== []) {

						$h .= '<tr class="tr-title">';
							$h .= '<td colspan="'.$columns.'">'.$this->getGroupTitle(ClosingAccrualLib::GROUP_SUPPLIER_DEPOSIT, $eFinancialYear).'</td>';
						$h .= '</tr>';

						foreach($candidatesDeposit as $candidate) {
							$h .= $this->getCandidateRow($form, $candidate, $isEditable);
						}

					}

				}

				$h .= $this->getTotalRow($eFinancialYear, $check);

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/** La case du tableau se grise comme celles qu'elle couvre : une saisie à la main se coche toujours, une candidate avec son compte. */
	protected function isCheckable(array $check): bool {

		return ($check['manualCandidates'] !== [] or array_filter($check['candidates'], fn($candidate) => $candidate['isAccountMissing'] === FALSE) !== []);

	}

	/** Le point est rendu par groupes en trésorerie, où `ClosingAccrualLib::getScreenData()` les a posés. */
	protected function isGrouped(array $check): bool {

		return ($check['groups'] !== []);

	}

	/**
	 * Le total du tableau et le montant de la marge ne comptent que ce qui est coché, et en trésorerie
	 * rien n'arrive coché (`ClosingAccrualLib::isCheckedByDefault()`). En lecture, sans case pour
	 * choisir, ils diraient 0,00 € sous des groupes qui disent ce qui a été trouvé : ils attendent que
	 * l'utilisateur puisse cocher, ou que les écritures soient passées.
	 */
	public static function hasTotal(FinancialYear $eFinancialYear, array $check): bool {

		return ($check['groups'] === [] or $check['isWritten'] or $eFinancialYear->acceptCheck());

	}

	/** Les lignes saisies incomplètes que l'aperçu a reçues, posées par `ClosingAccrualLib::getScreenData()`. */
	protected function hasManualPartials(array $check): bool {

		return ($check['manualPartials'] !== []);

	}

	/** La case du tableau ne regarde pas une pièce sans compte, qui ne se coche pas : `ClosingAccrualLib::getScreenData()` l'a pesée. */
	protected function isAllChecked(array $check): bool {

		return $check['isAllChecked'];

	}

	/**
	 * En cartes, la tête du tableau ne se lit plus : sa case prend une rangée à elle, dans un corps à part. Il
	 * porte tbody-group-sub pour que l'alternance de tbody-even (reboot.css), qui compte les corps et non leur
	 * affichage, ne le compte pas au bureau, où il est masqué : les groupes de la trésorerie y changeraient de bande.
	 */
	protected function getSelectionAllBody(\util\FormUi $form, array $check): string {

		$h = '<tbody class="tbody-group-sub util-table-stack-card-only">';
			$h .= '<tr>';
				$h .= '<td><label>'.$this->getSelectionAllBox($form, $check).' '.s("Tout cocher").'</label></td>';
			$h .= '</tr>';
		$h .= '</tbody>';

		return $h;

	}

	/**
	 * Le tableau de trésorerie (tour 2 de la planche, `creances-dettes/planche.md`) : les lignes par
	 * groupe, la colonne « Règlement » à la place de la période, qui ne répartit rien en trésorerie.
	 *
	 * Un groupe est une tête et ses lignes, qui se replie au-delà du seuil des piles du résumé : la tête
	 * porte le nombre, le TTC et une case qui coche tout le groupe. Une case d'un groupe replié reste
	 * dans la page, donc postée avec la sélection. Les pièces datées d'un exercice précédent forment le
	 * premier groupe, achats et ventes ensemble. Les deux boutons d'ajout restent hors des lignes
	 * repliables, sous leur famille ; le groupe des saisies à la main existe vide en saisie, masqué,
	 * pour que la première ligne ajoutée y entre.
	 *
	 * En lecture, sous 768 px, le tableau garde le tiers, la pièce et le TTC, comme `listForClosing()`.
	 * La tête de groupe court alors sur le tiers et la pièce, et une cellule masquée tient la place du
	 * règlement, du HT et de la TVA, pour que son montant reste sous le TTC qu'elle annonce.
	 */
	public function listByGroup(FinancialYear $eFinancialYear, array $check): string {

		$form = new \util\FormUi();
		$isEditable = $eFinancialYear->acceptCheck();
		$groups = $check['groups'];

		$columns = $isEditable ? 8 : 7;
		$hideSmall = $isEditable ? '' : ' hide-sm-down';

		$h = '<div class="mt-1">';

			$h .= '<table class="tbody-even'.($isEditable ? ' util-table-stack util-table-stack-md-down financial-year-accrual-table' : '').'">';

				$h .= '<thead>';
					$h .= '<tr>';
						if($isEditable) {
							$h .= '<th class="td-checkbox"><label>'.$this->getSelectionAllBox($form, $check).'</label></th>';
						}
						$h .= '<th>'.s("Tiers").'</th>';
						$h .= '<th>'.s("Pièce").'</th>';
						$h .= '<th class="'.trim($hideSmall).'">'.s("Règlement").'</th>';
						$h .= '<th class="text-end'.$hideSmall.'">'.s("HT").'</th>';
						$h .= '<th class="text-end'.$hideSmall.'">'.s("TVA").'</th>';
						$h .= '<th class="text-end">'.s("TTC").'</th>';
						$h .= '<th class="financial-year-accrual-account'.$hideSmall.'">'.s("Compte").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				if($isEditable) {
					$h .= $this->getSelectionAllBody($form, $check);
				}

				$h .= $this->getGroup($form, $eFinancialYear, $check, $groups[ClosingAccrualLib::GROUP_PREVIOUS], $isEditable);

				// Les achats : leur titre se montre seul en saisie, pour que le bouton d'ajout ait sa famille.
				if($groups[ClosingAccrualLib::GROUP_SUPPLIER]['count'] > 0) {
					$h .= $this->getGroup($form, $eFinancialYear, $check, $groups[ClosingAccrualLib::GROUP_SUPPLIER], $isEditable);
				} else if($isEditable) {
					$h .= '<tbody class="tbody-group-head"><tr class="tr-title"><td colspan="'.$columns.'">'.$this->getGroupTitle(ClosingAccrualLib::GROUP_SUPPLIER, $eFinancialYear).'</td></tr></tbody>';
				}

				if($isEditable and $check['proofsIncomplete'] > 0) {
					$h .= $this->getProofsIncompleteBody($check['proofsIncomplete'], $columns);
				}

				$h .= $this->getGroup($form, $eFinancialYear, $check, $groups[ClosingAccrualLib::GROUP_SUPPLIER_MANUAL], $isEditable);

				if($isEditable) {
					$h .= $this->getAddBody($form, ClosingAccrualLib::FAMILY_SUPPLIER, $columns);
				}

				$groupsCustomer = [ClosingAccrualLib::GROUP_CUSTOMER_BANK, ClosingAccrualLib::GROUP_CUSTOMER_LATE, ClosingAccrualLib::GROUP_CUSTOMER_NONE, ClosingAccrualLib::GROUP_CUSTOMER_MANUAL];

				// Les ventes, comme les achats : sans vente proposée, leur titre se montre seul en saisie, et le bouton
				// d'ajout ne se lit pas comme le second de celui des achats
				if($isEditable and array_sum(array_map(fn($group) => $groups[$group]['count'], $groupsCustomer)) === 0) {
					$h .= '<tbody class="tbody-group-head"><tr class="tr-title"><td colspan="'.$columns.'">'.$this->getGroupTitle(ClosingAccrualLib::GROUP_CUSTOMER_NONE, $eFinancialYear).'</td></tr></tbody>';
				}

				foreach($groupsCustomer as $group) {
					$h .= $this->getGroup($form, $eFinancialYear, $check, $groups[$group], $isEditable);
				}

				if($isEditable) {
					$h .= $this->getAddBody($form, ClosingAccrualLib::FAMILY_CUSTOMER, $columns);
				}

				// Les acomptes d'achat sous les ventes, après leur bouton d'ajout : entre les deux boutons, « Ajouter une créance »
				// suivait l'acompte sans titre de ventes au-dessus, et se lisait comme un ajout à son groupe
				$h .= $this->getGroup($form, $eFinancialYear, $check, $groups[ClosingAccrualLib::GROUP_SUPPLIER_DEPOSIT], $isEditable);

				$h .= $this->getGroup($form, $eFinancialYear, $check, $groups[ClosingAccrualLib::GROUP_CUSTOMER_DEPOSIT], $isEditable);

				if(self::hasTotal($eFinancialYear, $check)) {
					$h .= '<tbody>'.$this->getTotalRow($eFinancialYear, $check).'</tbody>';
				}

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un groupe, tête et lignes. Vide, il ne se montre pas, sauf celui des saisies à la main en saisie,
	 * posé masqué : c'est là que la première ligne ajoutée entre (`FinancialYearReconciliation.insertManual()`).
	 */
	protected function getGroup(\util\FormUi $form, FinancialYear $eFinancialYear, array $check, array $group, bool $isEditable): string {

		$isManual = in_array($group['key'], [ClosingAccrualLib::GROUP_SUPPLIER_MANUAL, ClosingAccrualLib::GROUP_CUSTOMER_MANUAL]);

		if($group['count'] === 0 and ($isManual and $isEditable) === FALSE) {
			return '';
		}

		$id = $this->getBlockId().'-group-'.$group['key'];
		$hide = ($group['count'] === 0) ? ' hide' : '';
		$hideSmall = $isEditable ? '' : ' hide-sm-down';

		$h = '<tbody class="tbody-group tbody-group-head tbody-group-fold'.($group['isOpen'] ? ' tbody-group-open' : '').$hide.'" id="'.$id.'">';
			$h .= '<tr class="tr-title util-table-stack-title-inline util-table-stack-title-check">';
				if($isEditable) {
					$h .= '<td class="td-checkbox"><label>'.$form->inputCheckbox(NULL, 1, ['checked' => $group['isAllChecked'], 'disabled' => $group['isCheckable'] ? NULL : 'disabled', 'onchange' => 'FinancialYearReconciliation.toggleGroup(this)']).'</label></td>';
				}
				$h .= '<td colspan="'.($hideSmall === '' ? 5 : 2).'">';
					$h .= '<a class="tbody-group-toggle" '.attr('onclick', 'this.closest("tbody").classList.toggle("tbody-group-open")').'>';
						$h .= '<span class="financial-year-accrual-group-title">';
							$h .= $this->getGroupTitle($group['key'], $eFinancialYear);
							$h .= ' '.\main\DesignUi::getCounter($group['count']);
						$h .= '</span>';
						$h .= \main\DesignUi::getFoldChevron();
					$h .= '</a>';
					$h .= $this->getGroupAccrued($group);
				$h .= '</td>';
				if($hideSmall !== '') {
					$h .= '<td colspan="3" class="'.trim($hideSmall).'"></td>';
				}
				$h .= '<td class="text-end" id="'.$id.'-amount">'.\util\TextUi::money($group['amountIncludingVat']).'</td>';
				$h .= '<td class="util-table-stack-table-only'.$hideSmall.'"></td>';
			$h .= '</tr>';
		$h .= '</tbody>';

		$h .= '<tbody class="tbody-group-sub'.$hide.'" id="'.$id.'-lines">';

			foreach($group['candidates'] as $candidate) {

				if($candidate['source'] === ClosingAccrualLib::SOURCE_MANUAL and $isEditable) {
					$h .= $this->getManualRow($check, $candidate['id'], $candidate);
				} else {
					$h .= $this->getCandidateRow($form, $candidate, $isEditable, isGrouped: TRUE);
				}

				if($candidate['deductedSignal'] !== NULL) {
					$h .= $this->getDeductedRow($eFinancialYear, $candidate, $isEditable);
				}

			}

		$h .= '</tbody>';

		return $h;

	}

	protected function getGroupTitle(string $group, FinancialYear $eFinancialYear): string {

		$date = \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE);

		return match($group) {
			ClosingAccrualLib::GROUP_PREVIOUS => s("Pièces datées d'un exercice précédent"),
			ClosingAccrualLib::GROUP_SUPPLIER => s("Achats non réglés"),
			ClosingAccrualLib::GROUP_SUPPLIER_MANUAL => s("Achats saisis à la main"),
			ClosingAccrualLib::GROUP_SUPPLIER_DEPOSIT => s("Acomptes d'achat sans facture définitive"),
			ClosingAccrualLib::GROUP_CUSTOMER_BANK => s("Ventes encaissées en banque après le {date}", ['date' => $date]),
			ClosingAccrualLib::GROUP_CUSTOMER_LATE => s("Ventes réglées après le {date} sans opération bancaire", ['date' => $date]),
			ClosingAccrualLib::GROUP_CUSTOMER_NONE => s("Ventes sans règlement enregistré"),
			ClosingAccrualLib::GROUP_CUSTOMER_MANUAL => s("Ventes saisies à la main"),
			ClosingAccrualLib::GROUP_CUSTOMER_DEPOSIT => s("Acomptes repris en produit"),
		};

	}

	/**
	 * Sous le titre des pièces anciennes, celles que la clôture précédente a constatées, qui arrivent cochées : le groupe
	 * replié cache leurs cases, qui partent pourtant avec la sélection. Le nombre des cases cochées changerait sous la
	 * case de tête sans que le titre soit rendu de nouveau, c'est la case de tête qui dit l'état de la sélection.
	 */
	protected function getGroupAccrued(array $group): string {

		if($group['key'] !== ClosingAccrualLib::GROUP_PREVIOUS or $group['accrued'] === 0) {
			return '';
		}

		$date = \util\DateUi::numeric($group['candidates'][0]['previousClosingDate'], \util\DateUi::DATE);

		return '<div class="util-annotation">'.p("dont {value} constatée à la clôture du {date}", "dont {value} constatées à la clôture du {date}", $group['accrued'], ['date' => $date]).'</div>';

	}

	/**
	 * Les justificatifs que le point ne peut pas proposer, faute de date ou de montant (planche 14,
	 * G1-4). Le lien porte le début de la phrase, qui reste visible quand le tableau défile à 360 px.
	 */
	protected function getProofsIncompleteBody(int $count, int $columns): string {

		$link = '<a href="'.\structure\StructureUi::urlProofs().'">';

		$h = '<tbody>';
			$h .= '<tr>';
				$h .= '<td></td>';
				$h .= '<td colspan="'.($columns - 1).'" class="color-muted">';
					$h .= p("<link>{value} justificatif à rapprocher</link> n'est pas complété.", "<link>{value} justificatifs à rapprocher</link> ne sont pas complétés.", $count, ['link' => $link]);
				$h .= '</td>';
			$h .= '</tr>';
		$h .= '</tbody>';

		return $h;

	}

	/** Le bouton qui ajoute une ligne à la main, dans son propre corps de tableau : il reste visible quand les groupes sont repliés. */
	protected function getAddBody(\util\FormUi $form, string $family, int $columns): string {

		$label = match($family) {
			ClosingAccrualLib::FAMILY_SUPPLIER => s("Ajouter une dette"),
			ClosingAccrualLib::FAMILY_CUSTOMER => s("Ajouter une créance"),
		};

		$h = '<tbody>';
			$h .= '<tr>';
				$h .= '<td></td>';
				$h .= '<td colspan="'.($columns - 1).'">';
					$h .= $form->button($label, ['class' => 'btn btn-outline-primary btn-xs', 'data-family' => $family, 'onclick' => 'FinancialYearReconciliation.addManual(this)']);
				$h .= '</td>';
			$h .= '</tr>';
		$h .= '</tbody>';

		return $h;

	}

	/**
	 * Où entre la ligne qu'un bouton d'ajout vient de demander : devant le bouton du tableau à
	 * l'engagement, à la fin des lignes de son groupe en trésorerie.
	 */
	public function getManualInsertId(array $check, string $family): string {

		if($this->isGrouped($check) === FALSE) {
			return $this->getBlockId().'-add';
		}

		$group = match($family) {
			ClosingAccrualLib::FAMILY_SUPPLIER => ClosingAccrualLib::GROUP_SUPPLIER_MANUAL,
			ClosingAccrualLib::FAMILY_CUSTOMER => ClosingAccrualLib::GROUP_CUSTOMER_MANUAL,
		};

		return $this->getBlockId().'-group-'.$group.'-lines';

	}

	/**
	 * Le règlement qui range la pièce dans son groupe, moyen et date comptable, puis le nombre des
	 * autres. Sans règlement après le dernier jour, ce qui a été réglé avant, en partie. Rien pour une
	 * ligne saisie, qui n'a pas de règlement.
	 */
	protected function getPayment(array $candidate): string {

		$h = $this->getPaymentShort($candidate);

		if(
			in_array($candidate['source'], [ClosingAccrualLib::SOURCE_MANUAL, ClosingAccrualLib::SOURCE_PROOF]) === FALSE and
			$candidate['ePaymentDeciding']->notEmpty() and
			$candidate['paymentsOther'] > 0
		) {
			$h .= '<div class="util-annotation">'.p("et {value} autre règlement", "et {value} autres règlements", $candidate['paymentsOther']).'</div>';
		}

		return $h;

	}

	/** Le même règlement en annotation sous le tiers, quand les colonnes manquent : celui qui range la pièce suffit, sans le nombre des autres. */
	protected function getPaymentShort(array $candidate): string {

		if($candidate['source'] === ClosingAccrualLib::SOURCE_MANUAL) {
			return '';
		}

		if($candidate['source'] === ClosingAccrualLib::SOURCE_PROOF) {
			return $this->getProofPayment($candidate['proofSettlement']);
		}

		if($candidate['source'] === ClosingAccrualLib::SOURCE_PASS_DEPOSIT) {
			return $this->getDepositRepriseShort($candidate);
		}

		if($candidate['source'] === ClosingAccrualLib::SOURCE_PURCHASE_DEPOSIT) {
			return $this->getPurchaseDepositPayment($candidate);
		}

		if($candidate['ePaymentDeciding']->notEmpty()) {
			return s("{method} le {date}", [
				'method' => encode($candidate['ePaymentDeciding']['methodName']),
				'date' => \util\DateUi::numeric($candidate['paymentDate'], \util\DateUi::DATE),
			]);
		}

		if($candidate['paymentsOther'] > 0) {
			return p("{value} règlement partiel", "{value} règlements partiels", $candidate['paymentsOther']);
		}

		return '';

	}

	/** Sous la facture définitive qui manque (getWhen()), ce qu'un acompte d'achat avait réglé au dernier jour. */
	protected function getPurchaseDepositPayment(array $candidate): string {

		$amountIncludingVat = (float)$candidate['eInvoicing']['priceIncludingVat'];

		if($candidate['paidBefore'] === 0.0) {
			$h = s("Non réglé");
		} else if(round($amountIncludingVat - $candidate['paidBefore'], 2) <= 0.0) {
			$h = s("Réglé");
		} else {
			$h = s("{paid} réglés sur {amount}", ['paid' => \util\TextUi::money($candidate['paidBefore']), 'amount' => \util\TextUi::money($amountIncludingVat)]);
		}

		return '<div>'.$this->getWhen($candidate).'</div><div>'.$h.'</div>';

	}

	/**
	 * Ce qui a réglé un justificatif après le dernier jour : le moyen et la date de l'opération bancaire
	 * ou de la ligne du cahier, l'opération seule quand son libellé ne suggère aucun moyen. Rien sans
	 * rattachement après le dernier jour.
	 */
	protected function getProofPayment(?array $settlement): string {

		if($settlement === NULL) {
			return '';
		}

		$date = \util\DateUi::numeric($settlement['date'], \util\DateUi::DATE);

		if($settlement['methodName'] === NULL) {
			return s("Opération bancaire le {date}", ['date' => $date]);
		}

		return s("{method} le {date}", [
			'method' => encode($settlement['methodName']),
			'date' => $date,
		]);

	}

	/**
	 * Une candidate, cochée ou non : sa pièce, sa période et ses montants ne se touchent pas, ils
	 * viennent de la comptabilité. Dans un groupe de trésorerie, la ligne est une fille de sa tête et
	 * dit son règlement plutôt que sa période (`listByGroup()`).
	 */
	protected function getCandidateRow(\util\FormUi $form, array $candidate, bool $isEditable, bool $isGrouped = FALSE): string {

		$hideSmall = $isEditable ? '' : ' hide-sm-down';

		$h = '<tr'.($isGrouped ? ' class="tr-sub"' : '').'>';
			if($isEditable) {
				$h .= '<td class="td-checkbox financial-year-accrual-check"><label>'.$form->inputCheckbox('candidate[]', $candidate['key'], ['checked' => $candidate['isChecked'], 'disabled' => $candidate['isAccountMissing'] ? 'disabled' : NULL, 'onchange' => 'FinancialYearReconciliation.previewSelection(this)']).'</label></td>';
			}
			$h .= '<td class="util-list-subject">';
				$h .= encode($candidate['name']);
				if($candidate['isThirdPartyMissing']) {
					$h .= '<div class="util-annotation">'.s("Pas encore dans vos tiers").'</div>';
				}
				if($candidate['isNew']) {
					$h .= '<div><span class="badge badge-info">'.s("Nouvelle depuis les écritures").'</span></div>';
				}
				if($hideSmall !== '') {
					$h .= '<div class="util-annotation hide-md-up">'.($isGrouped ? $this->getPaymentShort($candidate) : $this->getWhenShort($candidate)).'</div>';
				}
			$h .= '</td>';
			$h .= '<td>';
				$h .= $this->getDocument($candidate);
				$h .= $this->getPrevious($candidate);
				$h .= $this->getPurchaseDepositLines($candidate);
			$h .= '</td>';
			if($candidate['source'] === ClosingAccrualLib::SOURCE_PASS_DEPOSIT) {
				$h .= '<td class="util-table-stack-block'.$hideSmall.'">'.$this->getDepositReprise($candidate, $isEditable).'</td>';
			} else {
				$h .= '<td class="util-table-stack-block'.$hideSmall.'">'.($isGrouped ? $this->getPayment($candidate) : $this->getWhen($candidate)).'</td>';
			}
			$h .= '<td class="text-end'.$hideSmall.'" data-label="'.s("HT").'">'.\util\TextUi::money($candidate['amountExcludingVat']).'</td>';
			$h .= '<td class="text-end'.$hideSmall.'" data-label="'.s("TVA").'">'.\util\TextUi::money($candidate['vat']).'</td>';
			$h .= '<td class="text-end financial-year-accrual-total">'.\util\TextUi::money($candidate['amountIncludingVat']).'</td>';
			if($isEditable and $candidate['isAccountChosen']) {
				$h .= '<td class="util-table-stack-block financial-year-accrual-field" data-wrapper="accountNumber['.$candidate['key'].']" data-proof-account>';
					$h .= $this->getAccountField($form, $candidate['eAccount'], 'accountNumber['.$candidate['key'].']', ['classPrefix' => \account\AccountSetting::CHARGE_ACCOUNT_CLASS]);
					$h .= $this->getAccountMissingNotice($candidate['isAccountMissing']);
				$h .= '</td>';
			} else {
				$h .= '<td class="'.trim($hideSmall).'" data-label="'.s("Compte").'">'.($candidate['isAccountMissing'] ? $this->getAccountMissing() : encode(implode(', ', array_keys($candidate['accounts'])))).'</td>';
			}
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Sous un acompte d'achat, le libellé de chacune de ses lignes : c'est sur elles que la structure juge si un seul
	 * compte de charge suffit, ou si l'acompte mêle des natures qu'une saisie à la main répartit
	 * (`getPurchaseDepositNotice()`). Leur taux et leur HT se lisent sur l'acompte, que le numéro ouvre.
	 */
	protected function getPurchaseDepositLines(array $candidate): string {

		if($candidate['source'] !== ClosingAccrualLib::SOURCE_PURCHASE_DEPOSIT) {
			return '';
		}

		$eInvoicing = $candidate['eInvoicing'];

		if($eInvoicing['cLine']->empty()) {
			return '';
		}

		$names = [];

		foreach($eInvoicing['cLine'] as $eLine) {
			$names[] = \invoicing\LineUi::getName($eInvoicing, $eLine);
		}

		return '<div class="util-annotation financial-year-accrual-lines">'.implode('<br/>', $names).'</div>';

	}

	/**
	 * Au-dessus du tableau, quand la clôture propose un acompte d'achat, ce que cocher sa ligne constate et ce qui reste à
	 * faire : la livraison ne se lit nulle part, seule la structure la connaît, et la facture définitive est à réclamer.
	 * Une structure non assujettie passe le TTC en charge (`ClosingAccrualLib::getPurchaseDeposits()`).
	 */
	protected function getPurchaseDepositNotice(FinancialYear $eFinancialYear, array $check, bool $isPaidSaid): string {

		$date = \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE);

		$h = '<p>';
			// En trésorerie, la phrase du point au-dessus dit déjà qu'un acompte se coche réglé ou non (closeCheckDetail())
			$h .= ($isPaidSaid
				? s("Cochez l'acompte d'une commande livrée au plus tard le {date}.", ['date' => $date])
				: s("Cochez l'acompte d'une commande livrée au plus tard le {date}, qu'il soit réglé ou non.", ['date' => $date])
			).' ';
			$h .= $check['hasVat']
				? s("Son montant hors taxe entre alors dans les charges de l'exercice, et le compte {debt} tient la place de la facture définitive jusqu'à son arrivée.", ['debt' => \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS])
				: s("Son montant entre alors dans les charges de l'exercice, et le compte {debt} tient la place de la facture définitive jusqu'à son arrivée.", ['debt' => \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_TO_PAY_CLASS]);
			// L'import de l'engagement écrit l'acompte au compte d'acompte à sa date ; ailleurs, seul son règlement l'y écrit
			$h .= ' '.($eFinancialYear->isAccrualEnabled()
				? s("Laissez décoché l'acompte d'une commande pas encore livrée, il reste au compte {deposit}.", ['deposit' => \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS])
				: s("Laissez décoché l'acompte d'une commande pas encore livrée. Ce que vous en avez réglé reste au compte {deposit}.", ['deposit' => \account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEPOSIT_CLASS]));
		$h .= '</p>';

		// Le bouton d'ajout s'appelle comme la liste le rend, en groupes en trésorerie (`getAddBody()`)
		$add = $eFinancialYear->isCashAccounting() ? s("Ajouter une dette") : s("Ajouter une facture non parvenue");

		$h .= '<p>';
			$h .= s("Par « {add} », ajoutez le reste d'une commande que l'acompte ne paie qu'en partie, ou, pour un acompte qui mêle plusieurs natures de charge, laissez-le décoché et saisissez chaque nature.", ['add' => $add]).' ';
			$h .= s("Réclamez la facture définitive à votre fournisseur, qui doit en principe l'émettre dès la livraison.");
		$h .= '</p>';

		return $h;

	}

	/**
	 * Sous la pièce d'un exercice précédent que la clôture de l'exercice précédent a constatée, la mention qui dit
	 * pourquoi elle arrive cochée (`ClosingAccrualLib::applyPrevious()`). Le titre de son groupe dit déjà d'où elle vient.
	 */
	protected function getPrevious(array $candidate): string {

		if($candidate['isPrevious'] === FALSE or $candidate['isPreviousAccrued'] === FALSE) {
			return '';
		}

		$date = \util\DateUi::numeric($candidate['previousClosingDate'], \util\DateUi::DATE);

		return '<div class="util-annotation"><span class="color-success">'.\Asset::icon('check-lg').'</span> '.s("Constatée à la clôture du&nbsp;{date}", ['date' => $date]).'</div>';

	}

	/**
	 * Sous une facture d'achat dont une déclaration a déjà déduit la taxe, ce que la laisser décochée laisse au bilan, et
	 * les deux façons de la sortir de la liste quand elle n'était plus due : son règlement, que la liste des opérations
	 * bancaires rapproche, ou son avoir, qui se dépose avec les justificatifs. La ligne suit la case de la facture, que
	 * `FinancialYearReconciliation.updateDeducted()` regarde sans recharger. En lecture, seule la phrase reste : l'exercice
	 * clos ne se règle plus d'ici (`ClosingAccrualLib::getDeductedSignal()`).
	 */
	protected function getDeductedRow(FinancialYear $eFinancialYear, array $candidate, bool $isEditable): string {

		$signal = $candidate['deductedSignal'];

		$h = '<tr class="tr-sub'.($candidate['isChecked'] ? ' hide' : '').'" data-deducted>';
			$h .= '<td colspan="'.($isEditable ? 8 : 7).'" class="util-table-stack-block financial-year-accrual-deducted">';
				$h .= '<div class="financial-year-accrual-deducted-content">';
					$h .= '<div class="util-annotation color-warning">'.\Asset::icon('exclamation-triangle-fill').' '.s("La déclaration du {from} au {to} a déjà déduit la TVA de cette facture. Tant qu'elle n'est pas cochée, {amount} de cette TVA restent au compte {account} de votre bilan, sans dette fournisseur en face.", [
						'from' => \util\DateUi::numeric($signal['from'], \util\DateUi::DATE),
						'to' => \util\DateUi::numeric($signal['to'], \util\DateUi::DATE),
						'amount' => \util\TextUi::money($signal['amount']),
						'account' => \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS,
					]).'</div>';
					if($isEditable) {
						$h .= '<div class="mt-1">';
							$h .= '<a href="'.$this->getDeductedSettleUrl($eFinancialYear, $candidate).'" class="btn btn-outline-primary btn-xs">'.s("Rapprocher le règlement").'</a> ';
							$h .= '<a href="'.\structure\StructureUi::urlProofs().'" class="btn btn-outline-primary btn-xs">'.s("Enregistrer l'avoir").'</a>';
						$h .= '</div>';
					}
				$h .= '</div>';
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Les sorties d'argent du montant de la facture, de sa date au dernier jour de l'exercice : un règlement d'après ce
	 * jour laisse la facture due, et c'est alors la case qui la constate. L'opération trouvée se rapproche de la facture
	 * depuis son menu, qu'elle attende ses écritures (« Rapprocher ») ou les ait déjà (« Rapprocher une facture
	 * électronique »), d'où l'absence de filtre sur l'état.
	 */
	protected function getDeductedSettleUrl(FinancialYear $eFinancialYear, array $candidate): string {

		return \structure\StructureUi::urlBankOperations().'?'.http_build_query([
			'type' => \bank\Cashflow::DEBIT,
			'amount' => abs($candidate['amountIncludingVat']),
			'margin' => 1,
			'periodStart' => $candidate['documentDate'],
			'periodEnd' => $eFinancialYear['endDate'],
		]);

	}

	/** Sous le compte vide d'une ligne qui le choisit, la phrase que `reconciliation.js` cache dès qu'un compte est posé. */
	protected function getAccountMissingNotice(bool $isAccountMissing): string {
		return '<div class="util-annotation'.($isAccountMissing ? '' : ' hide').'" data-account-missing>'.s("Choisissez un compte pour constater cette dette.").'</div>';
	}

	/**
	 * Le compte d'une ligne saisie, ou d'un justificatif, qui se choisit sur sa ligne : celui que le
	 * tiers a d'habitude, à défaut aucun, et la case ne s'active qu'avec un compte (L3-29). La recherche
	 * se borne par `$autocompleteBody` : un justificatif ne propose que ce qu'il accepte (L3-47).
	 */
	protected function getAccountField(\util\FormUi $form, \account\Account $eAccount, string $name, array $autocompleteBody = []): string {

		return $form->dynamicField(new \journal\Operation(['account' => $eAccount]), $name, function(\PropertyDescriber $d) use($autocompleteBody) {
			$this->setCellField($d);
			$d->autocompleteBody = $autocompleteBody + $d->autocompleteBody;
			$d->placeholder = s("Compte...");
		});

	}

	/**
	 * Le champ d'une cellule, sans l'icône du describer, qui prendrait trop de place : dynamicField() garde le
	 * groupe qui aligne la croix d'effacement à sa droite.
	 */
	protected function setCellField(\PropertyDescriber $d): void {

		$d->prepend = NULL;
		$d->autocompleteDispatch = '#'.$this->getBlockId();
		$d->attributes['class'] = trim(($d->attributes['class'] ?? '').' financial-year-accrual-input');

	}

	/** Le compte manque sur l'article ou la ligne de la pièce, qui s'ouvre par son numéro : l'écran le dit comme l'import des ventes, sans autre geste. */
	protected function getAccountMissing(): string {

		return '<span class="color-warning">'.\Asset::icon('exclamation-triangle-fill').' '.s("Numéro de compte manquant").'</span>';

	}

	/**
	 * Une ligne saisie : le tiers, le libellé, le HT, la TVA et le compte se remplissent, le TTC
	 * s'en déduit sur place. Vide, elle vient d'« Ajouter une facture non parvenue » ; remplie, elle
	 * est relue du groupe passé. Chaque cellule porte le wrapper de son champ, c'est là que le refus
	 * du serveur s'accroche.
	 *
	 * Les champs sont ceux de `journal\Operation`, indexés comme `buildIndex()` les lit, et le tiers
	 * comme le compte passent par leur describer : le formulaire de la ligne est celui du journal.
	 */
	public function getManualRow(array $check, int $index, array $candidate = []): string {

		$form = new \util\FormUi();

		$candidate += [
			'family' => ClosingAccrualLib::FAMILY_SUPPLIER,
			'eThirdParty' => new \thirdParty\ThirdParty(),
			'eAccount' => new \account\Account(),
			'document' => '',
			'amountExcludingVat' => NULL,
			'vat' => NULL,
			'amountIncludingVat' => 0.0,
			'isChecked' => TRUE,
		];

		$preview = 'FinancialYearReconciliation.previewSelection(this)';

		$isGrouped = $this->isGrouped($check);

		$h = '<tr data-manual="'.$index.'"'.($isGrouped ? ' class="tr-sub"' : '').'>';
			$h .= '<td class="td-checkbox financial-year-accrual-check"><label>'.$form->inputCheckbox('manual['.$index.']', 1, ['checked' => $candidate['isChecked'], 'onchange' => $preview]).'</label></td>';
			$h .= '<td class="util-list-subject financial-year-accrual-field" data-wrapper="thirdParty['.$index.']">';
				$h .= $form->hidden('family['.$index.']', $candidate['family']);
				$h .= $form->dynamicField(new \journal\Operation(['thirdParty' => $candidate['eThirdParty']]), 'thirdParty['.$index.']', function(\PropertyDescriber $d) use($candidate) {
					$this->setCellField($d);
					$d->placeholder = match($candidate['family']) {
						ClosingAccrualLib::FAMILY_SUPPLIER => s("Fournisseur..."),
						ClosingAccrualLib::FAMILY_CUSTOMER => s("Client..."),
					};
				});
			$h .= '</td>';
			$h .= '<td class="util-table-stack-block financial-year-accrual-field" data-wrapper="document['.$index.']">';
				$h .= $form->text('document['.$index.']', $candidate['document'], ['placeholder' => s("Libellé..."), 'onchange' => $preview]);
			$h .= '</td>';
			// Le titre de son groupe dit déjà qu'elle est saisie à la main, et elle n'a pas de règlement
			$h .= '<td class="color-muted">';
				if($isGrouped === FALSE) {
					$h .= match($candidate['family']) {
						ClosingAccrualLib::FAMILY_SUPPLIER => s("Achat sans facture électronique"),
						ClosingAccrualLib::FAMILY_CUSTOMER => s("Vente sans facture"),
					};
				}
			$h .= '</td>';
			$h .= '<td class="text-end financial-year-accrual-number" data-wrapper="amount['.$index.']" data-label="'.s("HT").'">';
				$h .= $form->number('amount['.$index.']', $candidate['amountExcludingVat'], ['step' => 0.01, 'min' => 0, 'placeholder' => s("HT"), 'onchange' => $preview, 'oninput' => 'FinancialYearReconciliation.sumManual(this)']);
			$h .= '</td>';
			// Sans TVA, la cellule ne porte qu'un champ caché : en carte, son nom resterait seul
			$h .= '<td class="text-end financial-year-accrual-number"'.($check['hasVat'] ? ' data-label="'.s("TVA").'"' : '').'>';
				if($check['hasVat']) {
					$h .= $form->number('vat['.$index.']', $candidate['vat'], ['step' => 0.01, 'min' => 0, 'placeholder' => s("TVA"), 'onchange' => $preview, 'oninput' => 'FinancialYearReconciliation.sumManual(this)']);
				} else {
					$h .= $form->hidden('vat['.$index.']', 0);
				}
			$h .= '</td>';
			$h .= '<td class="text-end financial-year-accrual-total"><span data-manual-total>'.\util\TextUi::money($candidate['amountIncludingVat']).'</span></td>';
			$h .= '<td class="util-table-stack-block financial-year-accrual-field" data-wrapper="accountNumber['.$index.']">';
				$h .= $this->getAccountField($form, $candidate['eAccount'], 'accountNumber['.$index.']');
				$h .= $this->getAccountMissingNotice($candidate['eAccount']->empty());
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Les cellules de la ligne de total, sans la ligne : l'aperçu en remplace le contenu, une ligne de
	 * tableau ne se remplaçant pas entière par une instruction ajax (voir `index.v.php`).
	 */
	public function getTotalCells(FinancialYear $eFinancialYear, array $check): string {

		$isEditable = $eFinancialYear->acceptCheck();
		$hideSmall = $isEditable ? '' : ' hide-sm-down';

		$selected = array_merge(
			array_filter($check['candidates'], fn($candidate) => $candidate['isChecked']),
			$check['manualCandidates'],
			$check['manualPartials']
		);

		$h = '';
		if($isEditable) {
			$h .= '<td></td>';
		}
		$h .= '<td colspan="2" class="util-list-subject">'.($isEditable ? s("Total coché") : s("Total")).'</td>';
		$h .= '<td class="'.trim($hideSmall).'"></td>';
		$h .= '<td class="text-end'.$hideSmall.'" data-label="'.s("HT").'">'.\util\TextUi::money(round(array_sum(array_column($selected, 'amountExcludingVat')), 2)).'</td>';
		$h .= '<td class="text-end'.$hideSmall.'" data-label="'.s("TVA").'">'.\util\TextUi::money(round(array_sum(array_column($selected, 'vat')), 2)).'</td>';
		$h .= '<td class="text-end financial-year-accrual-total">'.\util\TextUi::money(round(array_sum(array_column($selected, 'amountIncludingVat')), 2)).'</td>';
		$h .= '<td class="'.trim($hideSmall).'"></td>';

		return $h;

	}

	/**
	 * La pesée de trésorerie (tour 2 de la planche, `creances-dettes/planche.md`), sous l'écriture
	 * proposée ou seule quand rien n'est coché. Les deux gestes du point se pèsent par ce qu'ils font
	 * du résultat de l'exercice, et par les ventes que le bilan ne montrera pas. Ne rien constater se
	 * déclare par « J'ai vérifié », posé sous sa pesée et non plus dans la marge du titre : un geste
	 * pesé ne se fait pas sans qu'on ait lu ce qu'il pèse.
	 */
	protected function getEntryWeigh(FinancialYear $eFinancialYear, array $check): string {

		if($check['weigh'] === []) {
			return '';
		}

		$weigh = $check['weigh'];
		$year = FinancialYearUi::getYear($eFinancialYear);
		$date = \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE);

		$salesLeft = ($weigh['salesLeftIncludingVat'] !== 0.0)
			? [
				'icon' => 'exclamation-circle',
				'text' => s("<b>{amount} TTC de ventes</b> non encaissées au {date} resteront hors de votre bilan.", ['amount' => \util\TextUi::money($weigh['salesLeftIncludingVat']), 'date' => $date]),
				'alert' => TRUE,
			]
			: NULL;

		$rest = $weigh['hasIncomeBook'] ? [s("Votre livre des recettes {year} ne change pas.", ['year' => $year])] : [];

		if($weigh['isVerify']) {

			$consequences = array_values(array_filter([
				$salesLeft,
				[
					'icon' => 'graph-up-arrow',
					'text' => s("<b>Votre résultat comptable {year}</b> restera à {amount}.", ['year' => $year, 'amount' => \util\TextUi::money($weigh['resultBefore'])]),
				],
			]));

			$h = '<div class="mt-1">'.\main\DesignUi::getWeigh('info', 'check2-circle', s("Vérifier ce point sans rien constater"), NULL, $consequences, $rest, NULL).'</div>';

			$button = new FinancialYearUi()->closeCheckVerify($eFinancialYear, $check, isSmall: FALSE);

			if($button !== '') {
				$h .= '<div class="util-card-buttons mt-1">'.$button.'</div>';
			}

			return $h;

		}

		$amounts = [
			'year' => $year,
			'before' => \util\TextUi::money($weigh['resultBefore']),
			'after' => \util\TextUi::money($weigh['resultAfter']),
			'sales' => \util\TextUi::money($weigh['salesExcludingVat']),
			'purchases' => \util\TextUi::money($weigh['purchasesExcludingVat']),
		];

		if($weigh['salesExcludingVat'] !== 0.0 and $weigh['purchasesExcludingVat'] !== 0.0) {
			$result = s("<b>Votre résultat comptable {year}</b> passera de {before} à {after}, avec {sales} HT de ventes et {purchases} HT d'achats constatés.", $amounts);
		} else if($weigh['salesExcludingVat'] !== 0.0) {
			$result = s("<b>Votre résultat comptable {year}</b> passera de {before} à {after}, avec {sales} HT de ventes constatées.", $amounts);
		} else if($weigh['purchasesExcludingVat'] !== 0.0) {
			$result = s("<b>Votre résultat comptable {year}</b> passera de {before} à {after}, avec {purchases} HT d'achats constatés.", $amounts);
		} else {
			$result = s("<b>Votre résultat comptable {year}</b> passera de {before} à {after}.", $amounts);
		}

		$consequences = array_values(array_filter([
			['icon' => 'graph-up-arrow', 'text' => $result],
			$salesLeft,
		]));

		return '<div class="mt-1">'.\main\DesignUi::getWeigh('info', 'journal-plus', s("Passer les écritures au {date}", ['date' => $date]), NULL, $consequences, $rest, TRUE).'</div>';

	}

	/**
	 * Le libellé d'une écriture, tel que `ClosingAccrualLib::getEntryLines()` le demande pour un
	 * groupe de candidates : la pièce et sa part pour une FNP, la vente ou l'ensemble des ventes du
	 * client pour une FAE, le libellé saisi pour une ligne à la main. Assez court pour une colonne du
	 * livre journal, assez dit pour qu'on sache d'où vient la ligne sans ouvrir la pièce.
	 *
	 * En trésorerie, une pièce se constate au compte de son tiers, 401 ou 411 : c'est une dette ou une
	 * créance, que son règlement soldera, et non une facture à recevoir ou à établir. Ce qui va au 408
	 * ou au 4181 garde FNP ou FAE (planche du tour 2, décision 1) : la saisie à la main, et le
	 * justificatif dont le vendeur n'est pas un tiers (L3-31). C'est donc la contrepartie qui décide.
	 */
	public static function getEntryDescription(array $group, FinancialYear $eFinancialYear): string {

		$year = FinancialYearUi::getYear($eFinancialYear);
		$candidate = $group['candidates'][0];
		$isThirdPartyAccount = ($group['isAwaitingDocument'] === FALSE);

		if($group['family'] === ClosingAccrualLib::FAMILY_SUPPLIER) {

			$document = self::getDescriptionDocument($candidate);

			if($isThirdPartyAccount) {
				return s("Dette {document}", ['document' => $document]);
			}

			if($candidate['daysTotal'] !== NULL and $candidate['daysInYear'] < $candidate['daysTotal']) {
				return s("FNP {document}, part {year}", ['document' => $document, 'year' => $year]);
			}

			return s("FNP {document}", ['document' => $document]);

		}

		// Les acomptes d'une souscription repris en produit pour sa part livrée, au débit du 4191
		if($candidate['source'] === ClosingAccrualLib::SOURCE_PASS_DEPOSIT) {
			return (count($group['candidates']) > 1)
				? s("Acomptes repris en produit, ventes livrées en {year}", ['year' => $year])
				: p("Acomptes {document} repris en produit, {value} livraison sur {total}", "Acomptes {document} repris en produit, {value} livraisons sur {total}", $candidate['deliveriesDone'], ['document' => $candidate['document'], 'total' => $candidate['deliveriesTotal']]);
		}

		if(count($group['candidates']) > 1) {
			return $isThirdPartyAccount
				? s("Créances ventes livrées en {year}", ['year' => $year])
				: s("FAE ventes livrées en {year}", ['year' => $year]);
		}

		// La part livrée d'une souscription
		if($candidate['source'] === ClosingAccrualLib::SOURCE_PASS) {
			return $isThirdPartyAccount
				? p("Créance {document}, {value} livraison sur {total}", "Créance {document}, {value} livraisons sur {total}", $candidate['deliveriesDone'], ['document' => $candidate['document'], 'total' => $candidate['deliveriesTotal']])
				: p("FAE {document}, {value} livraison sur {total}", "FAE {document}, {value} livraisons sur {total}", $candidate['deliveriesDone'], ['document' => $candidate['document'], 'total' => $candidate['deliveriesTotal']]);
		}

		// Une saisie, une facture ou une facture électronique n'ont pas de livraison à dater
		if($candidate['deliveredAt'] === NULL) {
			return $isThirdPartyAccount
				? s("Créance {document}", ['document' => $candidate['document']])
				: s("FAE {document}", ['document' => $candidate['document']]);
		}

		$date = \util\DateUi::numeric($candidate['deliveredAt'], \util\DateUi::DATE);

		if($candidate['eCash']->notEmpty()) {
			return $isThirdPartyAccount
				? s("Créance vente livrée le {date}", ['date' => $date])
				: s("FAE vente livrée le {date}", ['date' => $date]);
		}

		return $isThirdPartyAccount
			? s("Créance {document} livrée le {date}", ['document' => $candidate['document'], 'date' => $date])
			: s("FAE {document} livrée le {date}", ['document' => $candidate['document'], 'date' => $date]);

	}

	/**
	 * La pièce que cite le libellé : son numéro, ou pour un justificatif qui n'en a pas lu, son vendeur
	 * et sa date, un nom de fichier ne disant rien dans un grand livre (L3-44). Sans vendeur, le nom du
	 * fichier reste le seul repère.
	 */
	protected static function getDescriptionDocument(array $candidate): string {

		if($candidate['source'] !== ClosingAccrualLib::SOURCE_PROOF or $candidate['eProof']['number'] !== NULL or $candidate['name'] === '') {
			return $candidate['document'];
		}

		return s("{name} du {date}", [
			'name' => $candidate['name'],
			'date' => \util\DateUi::numeric($candidate['documentDate'], \util\DateUi::DATE),
		]);

	}

	/** La pièce d'une écriture : les numéros des factures du groupe, ou la journée du cahier, comme l'import nomme la sienne, ou le libellé saisi. */
	public static function getEntryDocument(array $group): string {

		$documents = [];

		foreach($group['candidates'] as $candidate) {

			$documents[] = $candidate['eCash']->notEmpty()
				? \cash\CashUi::getName($candidate['eCash'])
				: $candidate['document'];

		}

		return implode(', ', array_unique($documents));

	}

	/** La pièce, liée à son écran : le numéro et sa date, le numéro lu ou le nom du fichier d'un justificatif et sa date, ou la journée du cahier qui n'a que sa date, ou le libellé saisi qui n'a ni l'un ni l'autre. */
	protected function getDocument(array $candidate): string {

		if($candidate['source'] === ClosingAccrualLib::SOURCE_MANUAL) {
			return encode($candidate['document']);
		}

		$date = \util\DateUi::numeric($candidate['documentDate'], \util\DateUi::DATE);

		if($candidate['eCash']->notEmpty()) {
			return '<a href="'.\cash\CashUi::getUrl($candidate['eCash']).'">'.s("Journée du&nbsp;{date}", ['date' => $date]).'</a>';
		}

		if($candidate['eProof']->notEmpty()) {
			$url = \proof\ProofUi::url($candidate['eProof']);
		} else if($candidate['eInvoicing']->notEmpty()) {
			$url = \invoicing\InvoicingUi::url($candidate['eInvoicing']);
		} else if($candidate['eInvoice']->notEmpty()) {
			$url = \selling\InvoiceUi::url($candidate['eInvoice']);
		} else {
			$url = \selling\SaleUi::url($candidate['eSale']);
		}

		return s("{document} du&nbsp;{date}", [
			'document' => '<a href="'.$url.'">'.encode($candidate['document']).'</a>',
			'date' => $date,
		]);

	}

	/** Ce qui rattache la pièce à l'exercice : la période de service d'une facture, la livraison d'une vente, les livraisons faites d'une souscription, rien pour une ligne saisie, qui le dit, ni pour une pièce sans période ni livraison. */
	protected function getWhen(array $candidate): string {

		if($candidate['source'] === ClosingAccrualLib::SOURCE_PASS) {
			return p("{value} livraison faite sur {total}", "{value} livraisons faites sur {total}", $candidate['deliveriesDone'], ['total' => $candidate['deliveriesTotal']]);
		}

		if($candidate['source'] === ClosingAccrualLib::SOURCE_PURCHASE_DEPOSIT) {
			return s("Facture définitive manquante");
		}

		if($candidate['source'] === ClosingAccrualLib::SOURCE_MANUAL) {
			return match($candidate['family']) {
				ClosingAccrualLib::FAMILY_SUPPLIER => s("Achat sans facture électronique"),
				ClosingAccrualLib::FAMILY_CUSTOMER => s("Vente sans facture"),
			};
		}

		// Une pièce sans période ni livraison se rattache par sa propre date, que la colonne de la pièce donne déjà
		if($candidate['periodStartDate'] === NULL and $candidate['deliveredAt'] === NULL) {
			return '';
		}

		if($candidate['periodStartDate'] === NULL) {
			return s("Livrée le {date}", ['date' => \util\DateUi::numeric($candidate['deliveredAt'], \util\DateUi::DATE)]);
		}

		if($candidate['periodEndDate'] === NULL) {
			return s("Depuis le {date}", ['date' => \util\DateUi::numeric($candidate['periodStartDate'], \util\DateUi::DATE)]);
		}

		$period = s("{start} au {end}", [
			'start' => \util\DateUi::numeric($candidate['periodStartDate'], \util\DateUi::DATE),
			'end' => \util\DateUi::numeric($candidate['periodEndDate'], \util\DateUi::DATE),
		]);

		if($candidate['daysInYear'] < $candidate['daysTotal']) {
			$period .= ', '.$this->getDays($candidate);
		}

		return $period;

	}

	/** La même chose en annotation sous le tiers, quand les colonnes manquent : la part de l'exercice suffit. */
	protected function getWhenShort(array $candidate): string {

		if($candidate['source'] === ClosingAccrualLib::SOURCE_PASS_DEPOSIT) {
			return $this->getDepositRepriseShort($candidate);
		}

		if($candidate['daysTotal'] !== NULL and $candidate['daysInYear'] < $candidate['daysTotal']) {
			return $this->getDays($candidate);
		}

		return $this->getWhen($candidate);

	}

	protected function getDays(array $candidate): string {

		return p("{value} jour sur {total}", "{value} jours sur {total}", $candidate['daysInYear'], ['total' => $candidate['daysTotal']]);

	}

	/**
	 * La colonne de la ligne des acomptes d'une souscription, à la place de son règlement : le montant repris, le
	 * remboursement absent des écritures s'il y en a un, les livraisons faites, puis ce que la laisser décochée fait de
	 * leur produit. Cette dernière phrase ne vient qu'avec la case : en simulation, il n'y a rien à décocher.
	 */
	protected function getDepositReprise(array $candidate, bool $isEditable): string {

		$h = $this->getDepositAmount($candidate);

		if($candidate['refundMissing'] > 0.0) {
			$h .= '<div class="util-annotation">'.$this->getDepositRefundMissing($candidate).'</div>';
		}

		$h .= '<div class="util-annotation">'.p("{value} livraison faite sur {total}", "{value} livraisons faites sur {total}", $candidate['deliveriesDone'], ['total' => $candidate['deliveriesTotal']]).'</div>';

		if($isEditable) {
			$h .= '<div class="util-annotation">'.s("Si cette ligne reste décochée, le produit de ces livraisons n'entre qu'avec la facture finale.").'</div>';
		}

		return $h;

	}

	/**
	 * Le montant repris, et le remboursement rendu à l'abonné sans être importé, qui laisse son montant au 4191 : la
	 * version courte le garde, aucune autre colonne ne le dit. Elle se rend dans l'annotation sous le tiers, dont la
	 * phrase du remboursement prend la taille : une seconde annotation l'y rapetisserait.
	 */
	protected function getDepositRepriseShort(array $candidate): string {

		$h = $this->getDepositAmount($candidate);

		if($candidate['refundMissing'] > 0.0) {
			$h .= '<div>'.$this->getDepositRefundMissing($candidate).'</div>';
		}

		return $h;

	}

	protected function getDepositAmount(array $candidate): string {

		return s("{amount} d'acomptes repris en produit", ['amount' => \util\TextUi::money($candidate['amountIncludingVat'])]);

	}

	protected function getDepositRefundMissing(array $candidate): string {

		return s("Le remboursement de {amount} fait à l'abonné n'est pas dans vos écritures. Ce montant reste en acompte au compte {account} tant que vous n'avez pas importé ce remboursement.", ['amount' => \util\TextUi::money($candidate['refundMissing']), 'account' => \account\AccountSetting::THIRD_ACCOUNT_RECEIVED_DEPOSIT_CLASS]);

	}

}
?>
