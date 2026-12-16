<?php
namespace preaccounting;

/**
 * Symétrique de l'écran des ventes, sans sélecteur de source : un achat n'entre que par une facture
 * reçue, et aucune de ses lignes ne tient son compte d'ailleurs.
 */
Class PurchaseUi {

	/**
	 * En dessous de ce nombre, le geste de masse ne fait pas gagner de geste : deux rangs se règlent
	 * en deux clics sur leur propre bouton, et un troisième contrôle en tête du tableau se lit en
	 * plus, pas à la place.
	 */
	const PROPOSALS_MIN_ACCEPT_ALL = 3;

	public function __construct() {
		\Asset::css('preaccounting', 'preaccounting.css');
	}

	/** Le second niveau de « Import en comptabilité », comme l'écran d'une source de vente (`PreaccountingUi::getMonthHeader()`) */
	public function setPurchaseMeta(\StructureTemplate $t, \structure\Structure $eStructure, string $from, string $create): void {

		$t->title = PreaccountingUi::getImportPageTitle($eStructure);
		$t->canonical = \structure\StructureUi::urlBase($eStructure).'/import/achats?from='.$from;

		$t->nav = 'accounting';
		$t->subNav = 'import';

		$t->mainTitle = \main\DesignUi::getPageHeader(
			PreaccountingUi::getImportTitle($eStructure),
			back: \structure\StructureUi::urlBase($eStructure).'/import/ventes:synthese',
			create: $create
		);

	}

	public function getMonthTitle(string $from): string {

		$h = '<h2 class="mt-2 mb-2">';
			$h .= '<span class="badge badge-accounting">'.s("Factures reçues").'</span>';
			$h .= ' | '.s("{month} {year}", [
				'month' => \util\DateUi::getMonthName((int)mb_substr($from, 5, 2)),
				'year' => mb_substr($from, 0, 4),
			]);
		$h .= '</h2>';

		return $h;

	}

	public function getMissingAccountsHeader(\structure\Structure $eStructure, \Collection $cLine, string $from, int $step, bool $filtered = FALSE): string {

		$h = '<h3>'.\Asset::icon($step.'-circle-fill').' '.s("Les comptes de ces achats").'</h3>';

		$h .= '<div id="purchase-accounts-toolbar">'.$this->getMissingAccountsToolbar($eStructure, $cLine, $from, $filtered).'</div>';

		return $h;

	}

	/** ⚠️ Le geste de masse n'embarque que le PROPOSED : une ligne à choisir n'a aucun compte qu'il puisse écrire. */
	public function getMissingAccountsToolbar(\structure\Structure $eStructure, \Collection $cLine, string $from, bool $filtered = FALSE): string {

		$acceptable = PurchaseLib::getAcceptable($cLine)->count();
		$missing = PurchaseLib::getWithoutAccount($cLine)->count();
		$settled = $cLine->count() - $missing;

		$status = ($missing === 0)
			? '<b class="color-success">'.s("Tous les articles ont un compte.").'</b>'
			: '<b>'.p("{value} article sans compte", "{value} articles sans compte", $missing).'</b>';

		$gestures = '<div class="purchase-accounts-head-actions">';

			// Rendu s'il a de quoi masquer **et** de quoi garder : un filtre qui viderait le tableau
			// ne se relit pas plus qu'un filtre qui n'en retirerait rien.
			if($settled > 0 and $missing > 0) {

				// urlBase() et non urlConnected() : la route est déclarée en `/@/import/achats`,
				// où `@` est l'identifiant dans le chemin. urlConnected() le passe en paramètre et rend
				// une URL qu'aucune route ne sert — un 404 muet, sans rien en console.
				$url = \structure\StructureUi::urlBase($eStructure).'/import/achats?from='.$from;

				// GET : form.js:36 concatène les champs à l'URL, donc `from` y reste et la case décochée,
				// absente du FormData, retire `decision` d'elle-même.
				$form = new \util\FormUi();

				$gestures .= $form->openAjax($url, ['method' => 'get', 'class' => 'purchase-accounts-filter']);
					// requestSubmit() et non submit() : seul le premier lève l'événement que form.js écoute
					$gestures .= $form->checkbox('decision', '1', [
						'checked' => $filtered,
						'onchange' => 'this.form.requestSubmit()',
						'callbackLabel' => fn($input) => $input.' '.s("Seulement ce qui nécessite un paramétrage"),
					]);
				$gestures .= $form->close();

			}

			if($acceptable >= self::PROPOSALS_MIN_ACCEPT_ALL and $eStructure->canManageAccounting()) {

				$form = new \util\FormUi();

				$gestures .= $form->openAjax(\structure\StructureUi::urlConnected('/preaccounting/purchase:doAcceptAllAccounts', $eStructure));
					$gestures .= $form->hidden('from', $from);
					$gestures .= '<button type="submit" class="btn btn-sm btn-primary">'.s("Accepter toutes les propositions").'</button>';
				$gestures .= $form->close();

			}

		$gestures .= '</div>';

		return \main\DesignUi::getActionBar($status, $gestures, 'purchase-accounts-head');

	}

	// Un rang par couple, sauf quand le couple est mixte : il vaut alors une ligne, et le geste posé
	// dessus n'écrit que celle-là
	public function getMissingAccounts(\structure\Structure $eStructure, \Collection $cLine, array $accountLabels, string $from, bool $filtered = FALSE): string {

		// find() et non filter() : filter() mute la collection en place, et la tête du tableau compte
		// ensuite sur la liste entière pour dire combien de lignes le filtre masque.
		//
		// Le filtre ne peut plus vider le tableau : l'étape ne se rend que si une ligne attend un
		// compte, et c'est cette même lecture que le filtre retient.
		$cLineShown = $filtered
			? PurchaseLib::getWithoutAccount($cLine)
			: $cLine;

		// Le filet de défilement reste pour le format en colonnes : les six pistes ont chacune un plancher,
		// et rien ne garantit que leur somme tienne dans la largeur — un fournisseur au nom long ou un
		// article vu dans huit factures les pousse. Le débordement va alors au conteneur, jamais à la page.
		//
		// Trois chiffres de la feuille se mesurent et ne se devinent pas, et rien ne les rappelle là-bas.
		// Le plancher de la colonne de l'article : sans lui, elle absorbe seule ce que les cinq autres ne
		// cèdent pas, et un libellé s'y replie sur six lignes dès 768 px. La largeur minimale du champ en
		// deux lignes, 13.5rem : son texte de substitution occupe 119 px, plus 18 px de retrait interne et
		// 25 px pour la croix d'effacement, et il est alors la seule étiquette du champ — la grille perd
		// son en-tête à cette largeur. Et le champ y enjambe **deux** pistes : mis en face du seul montant,
		// c'est lui qui dicterait cette piste, et le fournisseur de la ligne du dessus se replierait dans
		// ce qui reste — mesuré à 360 px, il demande 155 px et n'en recevait que 129.
		$h = '<div class="util-overflow">';

			$h .= '<div class="util-table util-table-bordered purchase-accounts">';

				$h .= '<div class="util-table-head">';
					$h .= '<div>'.s("Fournisseur").'</div>';
					$h .= '<div>'.s("Vu dans").'</div>';
					$h .= '<div>'.s("Article acheté").'</div>';
					$h .= '<div class="text-end">'.s("Montant").'</div>';
					// « Numéro de compte » et non « compte de charge » : c'est le mot du menu d'action
					// groupée de cet écran, et un achat peut être une immobilisation.
					$h .= '<div>'.s("Numéro de compte").'</div>';
					$h .= '<div></div>';
				$h .= '</div>';

				// Sur les identifiants des factures et non sur ce qui s'affiche : deux factures homonymes
				// fusionneraient en un filet dont tous les liens mèneraient à la première.
				foreach(ResumeLib::groupConsecutive($cLineShown, fn($eLine) => implode(',', $eLine['cInvoicing']->getColumn('id'))) as $lines) {

					foreach($lines as $rank => $eLine) {

						// ⚠️ Le fournisseur et ses factures sont rendus sur **chaque** rang, et c'est la feuille
						// qui décide de les montrer : en colonne, le premier rang ne les porte qu'une fois, en deux
						// lignes chaque article est une carte qui se lit seule. Le balisage ne peut pas trancher,
						// il ne connaît pas la largeur.
						$h .= '<div class="util-table-row'.($rank === 0 ? '' : ' purchase-accounts-followup').'">';

							$h .= '<div class="purchase-accounts-supplier">';
								$h .= encode($eLine['eThirdParty']->getInvoiceName());
							$h .= '</div>';

							$h .= '<div class="purchase-accounts-referent">';
								$h .= $this->getInvoices($eLine);
							$h .= '</div>';

							$h .= '<div class="purchase-accounts-name">';
								$h .= \invoicing\LineUi::getName($eLine['invoicing'], $eLine);
							$h .= '</div>';

							$h .= '<div class="purchase-accounts-amount text-end color-muted">'.\util\TextUi::money($eLine['amount']).'</div>';

							$h .= $this->getAccountCell($eStructure, $eLine, $accountLabels, $from, $filtered);

							$h .= '<div class="purchase-accounts-buttons" id="purchase-actions-'.$eLine['id'].'">'.$this->getActions($eStructure, $eLine, $from, $filtered).'</div>';

						$h .= '</div>';

					}

				}

			$h .= '</div>';

		$h .= '</div>';

		if($filtered) {
			$h .= $this->getFilterNote();
		}

		return $h;

	}

	/**
	 * ⚠️ Un tableau qui escamote ce qu'il va écrire est un mauvais tableau : le filtre change ce qu'on
	 * regarde, jamais ce que l'import prend. Le dire est la contrepartie de le permettre.
	 */
	private function getFilterNote(): string {

		return '<div class="util-annotation purchase-accounts-note">'.s("L'import prend toutes les lignes du mois, y compris celles que le filtre masque.").'</div>';

	}

	/** L'étape des comptes dans la bêta des propositions par nature, rendue tant qu'un article attend. */
	public function getNatureHeader(int $step): string {

		$h = '<h3>'.\Asset::icon($step.'-circle-fill').' '.s("Les comptes de ces achats").'</h3>';
		$h .= \main\DesignUi::getCallout('info', s("Vos choix seront réutilisés pour les prochaines factures du même article."));

		return $h;

	}

	/**
	 * Ce qui reste à paramétrer, dans l'ordre des factures, puis ce qui est retenu, replié. Un bloc vide ne
	 * se rend pas, et les colonnes ne se titrent qu'au premier tableau : elles sont les mêmes d'un bloc à
	 * l'autre.
	 *
	 * @param $blocks PurchaseLib::getBlocks()
	 */
	public function getNatureBlocks(\structure\Structure $eStructure, array $blocks, array $accountLabels, string $from): string {

		$h = '';

		if($blocks['decide'] !== []) {

			$h .= \main\DesignUi::getTitle(NULL, $this->getNatureDecideTitle($eStructure, $blocks, $from), attributes: ['id' => 'purchase-accounts-title-decide']);

			$rows = '';

			foreach($blocks['decide'] as ['set' => $set, 'cLine' => $cLine]) {

				if($set === NULL) {
					$rows .= $this->getNatureRows($eStructure, $cLine, $accountLabels, $from);
				} else {
					$rows .= $this->getNatureSet($eStructure, $set, $accountLabels, $from);
					$rows .= $this->getNatureRows($eStructure, $cLine, $accountLabels, $from, set: $set['key']);
				}

			}

			$h .= $this->getNatureTable($rows, hasHead: TRUE);

		}

		if($blocks['settled']->notEmpty()) {

			$h .= \main\DesignUi::getFold(
				'<h4>'.\main\DesignUi::getFoldHead('<span>'.s("Déjà retenus").' '.\main\DesignUi::getCounter($blocks['settled']->count()).'</span>').'</h4>',
				// Sans têtes de colonnes, comme avant getFold() : la condition d'alors, lue après l'ouverture du pli, valait toujours
				// FALSE. Les rendre quand aucun bloc à retenir ne précède changerait l'écran, ce qui reste à décider
				$this->getNatureTable($this->getNatureRows($eStructure, $blocks['settled'], $accountLabels, $from, isFold: TRUE), hasHead: FALSE),
				class: ($h === '' ? '' : 'mt-2')
			);

		}

		return $h;

	}

	/**
	 * Le compteur dit ce qui reste à paramétrer, et se retire à zéro. Un seul rang proposé porte déjà son
	 * bouton : le geste de masse ne se rend qu'à partir de deux.
	 */
	public function getNatureDecideTitle(\structure\Structure $eStructure, array $blocks, string $from): string {

		$h = '<h4>'.s("À paramétrer");

		if($blocks['decideCount'] > 0) {
			$h .= ' '.\main\DesignUi::getCounter($blocks['decideCount']);
		}

		$h .= '</h4>';

		if($blocks['acceptable'] > 1 and $this->isNatureWritable($eStructure)) {

			$form = new \util\FormUi();

			$accept = $form->openAjax(\structure\StructureUi::urlConnected('/preaccounting/purchase:doAcceptAllAccounts', $eStructure));
				$accept .= $form->hidden('from', $from);
				$accept .= '<button type="submit" class="btn btn-sm btn-primary">'.s("Accepter les {value} propositions", $blocks['acceptable']).'</button>';
			$accept .= $form->close();

			$h .= \main\DesignUi::getActionBar($accept);

		}

		return $h;

	}

	private function getNatureTable(string $rows, bool $hasHead): string {

		$h = '<div class="util-overflow">';
			$h .= '<div class="util-table util-table-bordered purchase-accounts purchase-accounts-nature">';

				if($hasHead) {

					$h .= '<div class="util-table-head">';
						$h .= '<div>'.s("Fournisseur").'</div>';
						$h .= '<div>'.s("Vu dans").'</div>';
						$h .= '<div>'.s("Article acheté").'</div>';
						$h .= '<div class="text-end">'.s("Montant HT").'</div>';
						$h .= '<div>'.s("Numéro de compte").'</div>';
						$h .= '<div></div>';
					$h .= '</div>';

				}

				$h .= $rows;

			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les biens que l'import a écrits et qui attendent leur fiche, après l'import du mois. Le tableau reprend la
	 * grille de l'étape des comptes, un rang par écriture, et la facture ne se nomme qu'au premier de ses biens.
	 * Le bloc reste tant qu'une fiche manque, d'une visite à l'autre : une fiche créée ou rattachée recharge la
	 * page, et l'écriture en sort.
	 *
	 * @param $cOperation PurchaseLib::getAssetsByMonth()
	 */
	public function getAssets(\structure\Structure $eStructure, \Collection $cOperation, array $accountLabels, bool $hasVat): string {

		if($cOperation->empty()) {
			return '';
		}

		$h = '<div id="purchase-assets">';

			$h .= \main\DesignUi::getTitle('h4', s("À immobiliser").' '.\main\DesignUi::getCounter($cOperation->count()), class: 'mt-2');

			$h .= '<div class="util-overflow">';
				$h .= '<div class="util-table util-table-bordered purchase-accounts">';

					$h .= '<div class="util-table-head">';
						$h .= '<div>'.s("Fournisseur").'</div>';
						$h .= '<div>'.s("Vu dans").'</div>';
						$h .= '<div>'.s("Bien").'</div>';
						$h .= '<div class="text-end">'.($hasVat ? s("Montant HT") : s("Montant TTC")).'</div>';
						$h .= '<div>'.s("Numéro de compte").'</div>';
						$h .= '<div></div>';
					$h .= '</div>';

					foreach($cOperation as $eOperation) {

						$h .= '<div class="util-table-row'.($eOperation['isFollowup'] ? ' purchase-accounts-followup' : '').'">';

							$h .= '<div class="purchase-accounts-supplier">'.encode($eOperation['thirdParty']['name']).'</div>';

							$h .= '<div class="purchase-accounts-referent">'.new PreaccountingUi()->getReferents(new \Collection([$eOperation['eInvoicing']])).'</div>';

							$h .= '<div class="purchase-accounts-name"><div class="util-text-clamp util-text-clamp-2" '.attr('onclick', 'Preaccounting.unfoldPurchaseName(this)').'>'.encode($eOperation['assetName']).'</div></div>';

							$h .= '<div class="purchase-accounts-amount text-end color-muted">'.\util\TextUi::money($eOperation['assetAmount']).'</div>';

							$h .= '<div class="purchase-accounts-account">'.$this->getAccountValue($eOperation['accountNumber'], $accountLabels).'</div>';

							$h .= '<div class="purchase-accounts-buttons"><div class="flex-buttons">'.\asset\AssetUi::getOperationActions($eStructure, $eOperation).'</div></div>';

						$h .= '</div>';

					}

				$h .= '</div>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * La tête d'un groupe propose ses comptes une fois pour toutes ses lignes, sur leur total. Le liseré
	 * qui court de la tête à sa dernière ligne fait du groupe un seul bloc.
	 *
	 * ⚠️ Sortir une ligne du groupe et l'y remettre ne s'écrit pas : `preaccounting.js` recompte la
	 * tête avec le seuil qu'elle porte, et masque le groupe quand il ne le dépasse plus. Seul un compte
	 * cliqué ou tapé s'écrit, sur les lignes que la tête réunit à cet instant.
	 *
	 * @param $set PurchaseLib::getSetHead()
	 */
	private function getNatureSet(\structure\Structure $eStructure, array $set, array $accountLabels, string $from): string {

		return \main\DesignUi::getStackGroup($this->getNatureSetContent($eStructure, $set, $accountLabels), NULL, layout: 'title', class: 'purchase-accounts-set', attributes: [
			'id' => self::getNatureSetId($set['key']),
			'data-set' => $set['key'],
			'data-limit' => \account\AccountSetting::ASSET_THRESHOLD,
			'data-url' => \structure\StructureUi::urlConnected('/preaccounting/purchase:doChooseSet', $eStructure),
			'data-leave-url' => \structure\StructureUi::urlConnected('/preaccounting/purchase:doLeaveSet', $eStructure),
			'data-from' => $from,
		]);

	}

	/** Le groupe se nomme par sa facture et sa nature, que le `|` de sa clé sépare. */
	public static function getNatureSetId(string $key): string {

		return 'purchase-set-'.str_replace('|', '-', $key);

	}

	/**
	 * Le compte choisi en tête, cliqué ou tapé, y reste écrit dans le champ, et marqué parmi les propositions tant qu'on peut le changer :
	 * il est celui que reçoit une ligne remise dans le groupe (`Preaccounting.rejoinPurchaseSet()`).
	 */
	public function getNatureSetContent(\structure\Structure $eStructure, array $set, array $accountLabels): string {

		$h = '<div class="purchase-accounts-set-label">';
			$h .= s("Groupe de {value} articles", '<span class="purchase-accounts-set-count">'.$set['number'].'</span>');
			$h .= ' <span class="color-muted">· '.s("au‑delà de {value}&nbsp;HT", \util\TextUi::money(\account\AccountSetting::ASSET_THRESHOLD, precision: 0)).'</span>';
		$h .= '</div>';

		$h .= '<div class="purchase-accounts-set-amount text-end">'.\util\TextUi::money($set['amount']).'</div>';

		$h .= '<div class="purchase-accounts-set-accounts" '.attr('data-account-number', $set['accountNumber'] ?? '').'>';
			$h .= $this->getNatureSetField($eStructure, $set, $accountLabels);
			$h .= $this->getNaturePills(
				$eStructure, $set['accountNumbers'], $accountLabels, $set['accountNumber'], s("Propositions"), $set['asset'],
				fn(string $accountNumber) => attr('onclick', 'Preaccounting.choosePurchaseSet(this)')
			);
		$h .= '</div>';

		return $h;

	}

	/**
	 * Le champ de la tête, celui d'une ligne. Son choix ne s'envoie pas par le formulaire : les lignes qu'il
	 * écrit sont celles que l'écran garde dans le groupe à cet instant, que `preaccounting.js` réunit.
	 */
	private function getNatureSetField(\structure\Structure $eStructure, array $set, array $accountLabels): string {

		$accountNumber = $set['accountNumber'] ?? '';

		if($this->isNatureWritable($eStructure) === FALSE) {

			return ($accountNumber === '')
				? '<span class="color-muted">'.s("à choisir").'</span>'
				: $this->getAccountValue($accountNumber, $accountLabels);

		}

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/preaccounting/purchase:doChooseSet', $eStructure), [
			'class' => 'purchase-accounts-field',
		]);

			$eLineField = new \invoicing\Line([
				'account' => new \account\Account(),
				'accountNumber' => ($accountNumber === '') ? NULL : $accountNumber,
			]);

			$h .= $this->getAccountInput($form, $eStructure, $eLineField, $accountLabels, $set['accountNumbers']);

		$h .= $form->close();

		return $h;

	}

	/**
	 * ⚠️ Le fournisseur et ses factures sont rendus sur chaque rang, et c'est la feuille qui décide de
	 * les montrer : en colonne, le premier rang ne les porte qu'une fois, en deux lignes chaque article est une
	 * carte qui se lit seule.
	 *
	 * `data-order` rend aux lignes d'un groupe masqué l'ordre de leur facture, et `data-amount` permet
	 * à la tête de se recompter sans relire un montant formaté.
	 *
	 * @param $set la clé du groupe dont la tête précède ces rangs
	 * @param $isFold les rangs sont ceux de « Déjà retenus »
	 */
	private function getNatureRows(\structure\Structure $eStructure, \Collection $cLine, array $accountLabels, string $from, ?string $set = NULL, bool $isFold = FALSE): string {

		$inSet = ($set !== NULL);

		$h = '';

		foreach($cLine as $eLine) {

			$h .= '<div class="util-table-row'.($eLine['followup'] ? ' purchase-accounts-followup' : '').($inSet ? ' util-table-group-sub purchase-accounts-set-sub' : '').'" id="'.self::getNatureRowId($eLine).'" data-order="'.$eLine['id'].'"'.($inSet ? ' '.attr('data-set', $set).' '.attr('data-amount', $eLine['amount']) : '').'>';

				$h .= '<div class="purchase-accounts-supplier">'.encode($eLine['eThirdParty']->getInvoiceName()).'</div>';
				$h .= '<div class="purchase-accounts-referent">'.$this->getInvoices($eLine).'</div>';
				$h .= '<div class="purchase-accounts-name"><div class="util-text-clamp util-text-clamp-2" '.attr('onclick', 'Preaccounting.unfoldPurchaseName(this)').'>'.\invoicing\LineUi::getName($eLine['invoicing'], $eLine).'</div></div>';
				$h .= '<div class="purchase-accounts-amount text-end color-muted">'.\util\TextUi::money($eLine['amount']).'</div>';

				$h .= '<div class="purchase-accounts-account" id="purchase-account-'.$eLine['id'].'">';
					$h .= $this->getNatureContent($eStructure, $eLine, $accountLabels, $from, $inSet, $isFold);
				$h .= '</div>';

				$h .= '<div class="purchase-accounts-buttons" id="purchase-actions-'.$eLine['id'].'">'.$this->getNatureActions($eStructure, $eLine, $from, $inSet, $isFold).'</div>';

			$h .= '</div>';

		}

		return $h;

	}

	public static function getNatureRowId(\invoicing\Line $eLine): string {

		return 'purchase-row-'.$eLine['id'];

	}

	/**
	 * Le compte d'un rang, dans un champ qui reste là quel que soit son état : un compte retenu se change en
	 * y tapant un autre.
	 *
	 * Une ligne de groupe porte ses deux formes, et la feuille montre celle que dit la classe du rang :
	 * dans le groupe, le compte que la tête lui a donné, hors du groupe, ce qu'elle propose seule. Sortir
	 * et remettre ne passent donc pas par le serveur, et une réponse qui repeint la cellule la rend entière.
	 *
	 * @param $inSet le rang appartient à un groupe
	 * @param $isFold le rang est sous « Déjà retenus », où il ne montre que son compte
	 */
	public function getNatureContent(\structure\Structure $eStructure, \invoicing\Line $eLine, array $accountLabels, string $from, bool $inSet = FALSE, bool $isFold = FALSE): string {

		// Une ligne de frais répartie montre sa répartition partout, « Déjà retenus » compris : son compte seul
		// dirait une charge entière
		if($eLine['share'] !== NULL and $eLine['share']['mode'] !== PurchaseLib::SHARE_NONE) {
			return $this->getShare($eStructure, $eLine, $accountLabels, $from);
		}

		if($isFold) {
			return $this->getNatureField($eStructure, $eLine, $accountLabels, $from, $eLine['accountNumber'], [], isFold: TRUE);
		}

		if($inSet === FALSE) {
			return $this->getNatureAlone($eStructure, $eLine, $accountLabels, $from).$this->getShareGoods($eStructure, $eLine, $from);
		}

		$accountNumberWritten = ($eLine['state'] === PurchaseLib::SETTLED) ? $eLine['accountNumber'] : '';
		$isWritable = $this->isNatureWritable($eStructure);

		$h = '<div class="purchase-accounts-place-set" '.attr('data-account-number', $accountNumberWritten).'>';
			$h .= $this->getNatureField($eStructure, $eLine, $accountLabels, $from, $accountNumberWritten, [], inSet: TRUE);
			if($isWritable) {
				$h .= '<div class="purchase-accounts-under"><a '.attr('onclick', 'Preaccounting.leavePurchaseSet(this)').'>'.s("Sortir du groupe").'</a></div>';
			}
		$h .= '</div>';

		$h .= '<div class="purchase-accounts-place-alone">';
			$h .= $this->getNatureAlone($eStructure, $eLine, $accountLabels, $from, inSet: TRUE);
			if($isWritable) {
				$h .= '<div class="purchase-accounts-under"><a '.attr('onclick', 'Preaccounting.rejoinPurchaseSet(this)').'>'.s("Remettre dans le groupe").'</a></div>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * Un compte proposé est déjà écrit dans le champ et attend « Accepter », les autres comptes de la nature
	 * se cliquent dessous. Sans compte par défaut, ils se cliquent tous, et un choix entre une charge et une
	 * immobilisation mène à l'aide. Un rang retenu garde sous son champ les comptes de sa nature, le sien
	 * marqué, pour qu'un autre se reprenne d'un clic.
	 */
	private function getNatureAlone(\structure\Structure $eStructure, \invoicing\Line $eLine, array $accountLabels, string $from, bool $inSet = FALSE): string {

		$choice = $eLine['choice'];
		$isSettled = ($eLine['state'] === PurchaseLib::SETTLED);

		if($choice === NULL) {
			return $this->getNatureField($eStructure, $eLine, $accountLabels, $from, $isSettled ? $eLine['accountNumber'] : '', [], inSet: $inSet);
		}

		$isProposed = ($choice['accountNumber'] !== '');
		$accountNumbers = array_values(array_diff($choice['accountNumbers'], [$choice['accountNumber']]));

		$accountNumber = $isSettled ? $eLine['accountNumber'] : $choice['accountNumber'];

		$h = $this->getNatureField($eStructure, $eLine, $accountLabels, $from, $accountNumber, [$choice['accountNumber'], ...$accountNumbers], inSet: $inSet);

		if($accountNumbers !== []) {

			$h .= $this->getNaturePills(
				$eStructure, $accountNumbers, $accountLabels, $isSettled ? $eLine['accountNumber'] : NULL,
				$isProposed ? s("Autres propositions") : s("Propositions"),
				($isProposed === FALSE and $choice['asset']),
				fn(string $accountNumberPill) => attrs([
					'data-ajax' => \structure\StructureUi::urlConnected('/preaccounting/purchase:doChooseAccount', $eStructure),
					'post-line' => $eLine['id'],
					'post-from' => $from,
					'post-account-number' => $accountNumberPill,
				] + ($inSet ? ['post-set' => '1'] : []))
			);

		}

		return $h;

	}

	/**
	 * Le champ de recherche du compte, dont le choix vaut envoi par le délégué du paquet
	 * (`preaccounting.js`). Les comptes de la nature y passent en tête de la liste.
	 *
	 * ⚠️ La valeur affichée se nomme par les intitulés que la page a déjà lus, et non par le défaut du
	 * describer, qui lirait chaque compte en base, un rang après l'autre.
	 *
	 * ⚠️ En lecture seule ou sur un exercice clos, le champ cède la place à son compte, ou à un énoncé :
	 * une cellule vide se lirait comme une donnée qui n'a pas chargé.
	 *
	 * @param $accountNumbers les comptes de la nature, mis en tête de la liste
	 */
	private function getNatureField(\structure\Structure $eStructure, \invoicing\Line $eLine, array $accountLabels, string $from, string $accountNumber, array $accountNumbers, bool $inSet = FALSE, bool $isFold = FALSE): string {

		if($this->isNatureWritable($eStructure) === FALSE) {

			return ($accountNumber === '')
				? '<span class="color-muted">'.s("à choisir").'</span>'
				: $this->getAccountValue($accountNumber, $accountLabels);

		}

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/preaccounting/purchase:doChooseAccount', $eStructure), [
			'class' => 'purchase-accounts-field',
		]);

			$h .= $form->hidden('line', $eLine);
			$h .= $form->hidden('from', $from);

			// La réponse repeint la cellule sous la forme que le rang avait : sans eux, une ligne de groupe
			// perdrait sa seconde forme, et un rang retenu le champ seul de « Déjà retenus »
			if($inSet) {
				$h .= $form->hidden('set', '1');
			}

			if($isFold) {
				$h .= $form->hidden('fold', '1');
			}

			$eLineField = new \invoicing\Line([
				'id' => $eLine['id'],
				'account' => new \account\Account(),
				'accountNumber' => ($accountNumber === '') ? NULL : $accountNumber,
			]);

			$h .= $this->getAccountInput($form, $eStructure, $eLineField, $accountLabels, $accountNumbers);

		$h .= $form->close();

		return $h;

	}

	/**
	 * Le champ de recherche du compte, celui d'une ligne comme celui de la tête d'un groupe.
	 *
	 * @param $accountNumbers les comptes de la nature, mis en tête de la liste
	 */
	private function getAccountInput(\util\FormUi $form, \structure\Structure $eStructure, \invoicing\Line $eLineField, array $accountLabels, array $accountNumbers): string {

		// Le describer s'exécute lié au formulaire (`Closure::call()`) : l'intitulé se lit avant
		$accountLabel = ($eLineField['accountNumber'] === NULL) ? '' : $this->getAccountLabel($accountLabels, $eLineField['accountNumber']);

		return $form->dynamicField($eLineField, 'accountNumber', function($d) use($eStructure, $accountLabel, $accountNumbers) {

			$d->label = NULL;
			$d->placeholder = s("Numéro ou intitulé du compte…");
			$d->attributes['data-preaccounting-account'] = 'inline';

			$d->autocompleteUrl = \structure\StructureUi::urlConnected('/preaccounting/purchase:query', $eStructure);

			$body = [];

			foreach(array_values(array_filter($accountNumbers)) as $index => $accountNumberFirst) {
				$body['accounts['.$index.']'] = $accountNumberFirst;
			}

			$d->autocompleteBody = $body;

			// Le défaut du describer lirait chaque compte en base ; sans lui, le cadriciel rend la valeur du
			// champ par `autocompleteResults`. Un défaut d'élément n'y paraîtrait que s'il existe en base, ce
			// qu'un compte nommé par son seul intitulé n'est pas
			$d->autocompleteDefault = NULL;
			$d->autocompleteResults = fn(string $accountNumber) => \account\AccountUi::getAutocomplete($eStructure, new \account\Account([
				'class' => $accountNumber,
				'description' => $accountLabel,
				'vatRate' => NULL,
			]));

		});

	}

	/**
	 * Un compte se choisit d'un clic. En lecture seule ou sur un exercice clos, la pastille dit le compte
	 * sans le recevoir.
	 *
	 * @param $chosen le compte retenu, marqué parmi les autres tant qu'on peut le changer
	 * @param $asset le choix se fait entre une charge et une immobilisation, et l'aide le tranche
	 * @param $attributes ce que porte la pastille d'un compte pour s'écrire
	 */
	private function getNaturePills(\structure\Structure $eStructure, array $accountNumbers, array $accountLabels, ?string $chosen, string $label, bool $asset, \Closure $attributes): string {

		$isWritable = $this->isNatureWritable($eStructure);

		$h = '<div class="purchase-accounts-pills">';

			$h .= '<span class="purchase-accounts-pills-label">'.$label.' :</span>';

			foreach($accountNumbers as $accountNumber) {

				$accountLabel = $this->getAccountLabel($accountLabels, $accountNumber);
				if($isWritable) {
					$class = 'btn btn-xxs btn-outline-primary'.($accountNumber === $chosen ? ' btn-chosen' : '');
					$h .= '<a '.$attributes($accountNumber).' '.attr('data-account-number', $accountNumber).' class="'.$class.'">'.encode($accountNumber).(($accountLabel === '') ? '' : ' - '.encode($accountLabel)).'</a>';
				} else {
					$h .= '<span><span class="badge badge-reference">'.encode($accountNumber).'</span>'.(($accountLabel === '') ? '' : ' - '.encode($accountLabel)).'</span>';
				}

			}

			if($asset) {
				$h .= '<a href="/articles/asset/vocabulaire-des-immobilisations" target="_blank" class="purchase-accounts-help">'.\Asset::icon('question-circle').' '.s("Charge ou immobilisation ?").'</a>';
			}

		$h .= '</div>';

		return $h;

	}

	/** Le droit et l'état de l'exercice sont lus par les mêmes méthodes que les routes qui écrivent. */
	private function isNatureWritable(\structure\Structure $eStructure): bool {

		return ($eStructure->canManageAccounting() and $eStructure['eFinancialYear']->acceptAccountingWrite());

	}

	/**
	 * « Accepter » en contour : il écrit, mais sur un rang que l'on a encore à lire, au milieu d'autres qui
	 * attendent leur compte. Un rang retenu ne porte rien : le bouton qui disparaît dit que le geste est
	 * fait. Dans un groupe, la feuille masque la colonne : c'est la tête qui décide.
	 */
	public function getNatureActions(\structure\Structure $eStructure, \invoicing\Line $eLine, string $from, bool $inSet = FALSE, bool $isFold = FALSE): string {

		if(
			$isFold or
			$this->isNatureWritable($eStructure) === FALSE or
			$eLine['state'] === PurchaseLib::SETTLED or
			$eLine['choice'] === NULL or
			$eLine['choice']['accountNumber'] === ''
		) {
			return '';
		}

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/preaccounting/purchase:doAcceptAccount', $eStructure));
			$h .= $form->hidden('line', $eLine);
			$h .= $form->hidden('from', $from);
			if($inSet) {
				$h .= $form->hidden('set', '1');
			}
			$h .= '<button type="submit" class="btn btn-sm btn-outline-primary">'.s("Accepter").'</button>';
		$h .= $form->close();

		return '<div class="purchase-accounts-actions">'.$h.'</div>';

	}

	/**
	 * Les biens de la facture sous une ligne de frais qui n'est pas répartie, un bouton chacun : le bien
	 * cliqué prend toute la ligne. À partir de deux biens, la ligne se répartit aussi entre eux ; sous un
	 * seul, « Laisser une part en charge » commence comme le clic sur le bien, et le tableau s'ouvre sur la
	 * ligne retenue (`getShare()`).
	 */
	private function getShareGoods(\structure\Structure $eStructure, \invoicing\Line $eLine, string $from): string {

		if($eLine['share'] === NULL or $this->isNatureWritable($eStructure) === FALSE) {
			return '';
		}

		$url = \structure\StructureUi::urlConnected('/preaccounting/purchase:doShareLine', $eStructure);

		$h = '<div class="purchase-accounts-pills">';

			$h .= '<span class="purchase-accounts-pills-label">'.s("Avec le bien").' :</span>';

			foreach($eLine['share']['goods'] as $lineId => $good) {
				$h .= '<a '.attrs(['data-ajax' => $url, 'data-ajax-class' => 'PreaccountingPurchaseQuery', 'post-line' => $eLine['id'], 'post-from' => $from, 'post-good' => $lineId]).' class="btn btn-xxs btn-outline-primary">'.encode($good['name']).'</a>';
			}

		$h .= '</div>';

		if(count($eLine['share']['goods']) > 1) {
			$h .= '<div class="purchase-accounts-under"><a '.attrs(['data-ajax' => $url, 'data-ajax-class' => 'PreaccountingPurchaseQuery', 'post-line' => $eLine['id'], 'post-from' => $from, 'post-split' => '1']).'>'.s("Répartir entre les biens").'</a></div>';
		} else {
			$h .= '<div class="purchase-accounts-under"><a '.attrs(['data-ajax' => $url, 'data-ajax-class' => 'PreaccountingPurchaseQuery', 'post-line' => $eLine['id'], 'post-from' => $from, 'post-good' => array_key_first($eLine['share']['goods'])]).'>'.s("Laisser une part en charge").'</a></div>';
		}

		return $h;

	}

	/**
	 * Une ligne de frais répartie : comptée avec un seul bien, son compte et le bien qu'elle rejoint ;
	 * sinon le tableau de ses parts, une par bien et celle qui reste en charge. Les deux se défont vers la
	 * proposition de charge, entière. Sous le seul bien de sa facture, la ligne comptée avec lui porte
	 * aussi son tableau, que « Laisser une part en charge » ouvre sans rien écrire.
	 */
	private function getShare(\structure\Structure $eStructure, \invoicing\Line $eLine, array $accountLabels, string $from): string {

		$share = $eLine['share'];
		$isWritable = $this->isNatureWritable($eStructure);

		$unshare = $isWritable ? attrs([
			'data-ajax' => \structure\StructureUi::urlConnected('/preaccounting/purchase:doShareLine', $eStructure),
			'data-ajax-class' => 'PreaccountingPurchaseQuery',
			'post-line' => $eLine['id'],
			'post-from' => $from,
			'post-unshare' => '1',
		]) : NULL;

		if($share['mode'] === PurchaseLib::SHARE_GOOD) {

			$h = '<div>'.$this->getAccountValue($share['accounts'][$share['good']['lines'][0]], $accountLabels).'</div>';

			$h .= '<div class="purchase-accounts-under">';
				$h .= '<span class="color-muted">'.s("Comptée avec {value}", encode($share['good']['name'])).'</span>';
				if($isWritable) {
					$h .= ' · <a '.$unshare.'>'.s("Détacher").'</a>';
				}
				if($isWritable and count($share['goods']) === 1) {
					$h .= ' · <a '.attr('onclick', 'Preaccounting.openPurchaseShare(this)').'>'.s("Laisser une part en charge").'</a>';
				}
			$h .= '</div>';

			if($isWritable === FALSE or count($share['goods']) > 1) {
				return $h;
			}

			$h = '<div class="purchase-accounts-share-closed">'.$h.'</div>';

			$h .= '<div class="purchase-accounts-share-opened" hidden>';
				$h .= $this->getShareTable($eStructure, $eLine, $from);
				$h .= '<div class="purchase-accounts-under"><a '.attr('onclick', 'Preaccounting.closePurchaseShare(this)').'>'.s("Annuler").'</a></div>';
			$h .= '</div>';

			return $h;

		}

		$h = $this->getShareTable($eStructure, $eLine, $from);

		if($isWritable) {
			$h .= '<div class="purchase-accounts-under"><a '.$unshare.'>'.s("Ne plus répartir").'</a></div>';
		}

		return $h;

	}

	/**
	 * Le tableau des parts, sur le modèle de la ventilation des ventes à la clôture
	 * (`ClosingSaleBreakdownUi::getDistributionTable()`). Une part enregistrée s'envoie au `change` de son
	 * champ, le reste à répartir se relit à la frappe (`Preaccounting.refreshPurchaseShare()`), et le refus
	 * d'une somme fausse tombe sous le tableau, sur un `data-wrapper` sans champ.
	 */
	private function getShareTable(\structure\Structure $eStructure, \invoicing\Line $eLine, string $from): string {

		$share = $eLine['share'];
		$isWritable = $this->isNatureWritable($eStructure);

		$form = new \util\FormUi();

		$rows = '';

		foreach($share['cLineAsset'] as $id => $eLineAsset) {
			$rows .= $this->getShareRow($form, $share['accounts'][$id], encode($eLineAsset['name']), (string)$id, $share['amounts'][$id], $isWritable);
		}

		$rows .= $this->getShareRow($form, $share['accountNumber'], s("En charge"), \invoicing\LineShare::CHARGE, $share['charge'], $isWritable);

		$table = '<table class="tr-even">';
			$table .= '<thead>';
				$table .= '<tr>';
					$table .= '<th>'.s("Part").'</th>';
					$table .= '<th class="text-end">'.s("Montant").'</th>';
				$table .= '</tr>';
			$table .= '</thead>';
			$table .= '<tbody>';
				$table .= $rows;
				$table .= '<tr class="tr-bold">';
					$table .= '<td>'.s("Reste à répartir").'</td>';
					$table .= '<td class="text-end purchase-accounts-share-remaining">'.\util\TextUi::money(0.0).'</td>';
				$table .= '</tr>';
			$table .= '</tbody>';
		$table .= '</table>';

		if($isWritable === FALSE) {
			return '<div class="purchase-accounts-share">'.$table.'</div>';
		}

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/preaccounting/purchase:doShareLine', $eStructure), [
			'class' => 'purchase-accounts-share',
			'data-total' => $share['total'],
		]);

			$h .= $form->hidden('line', $eLine);
			$h .= $form->hidden('from', $from);
			$h .= $form->hidden('origin', '');

			$h .= $table;

			$h .= '<div data-wrapper="amount"></div>';

		$h .= $form->close();

		return $h;

	}

	/** @param $index l'id de la ligne du bien, ou `LineShare::CHARGE` */
	private function getShareRow(\util\FormUi $form, string $accountNumber, string $name, string $index, float $amount, bool $isWritable): string {

		if($isWritable) {
			$value = '<div class="purchase-accounts-share-amount" '.attr('data-wrapper', 'amount['.$index.']').'>';
				$value .= $form->inputGroup(
					$form->number('amount['.$index.']', self::getShareValue($amount), [
						'min' => 0,
						'step' => 0.01,
						'class' => 'text-end',
						'oninput' => 'Preaccounting.refreshPurchaseShare(this)',
						'onchange' => 'Preaccounting.savePurchaseShare(this)',
					]).
					$form->unit(s("€"))
				);
			$value .= '</div>';
		} else {
			$value = \util\TextUi::money($amount);
		}

		$h = '<tr>';
			$h .= '<td><span class="mono">'.encode($accountNumber).'</span> '.$name.'</td>';
			$h .= '<td class="text-end">'.$value.'</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * La valeur d'un champ de part, au centime : « 10 » à côté de « 23,33 » se lirait comme une autre unité.
	 * La réponse d'une part enregistrée réécrit les champs avec la même (`purchase.v.php`).
	 */
	public static function getShareValue(float $amount): string {

		return number_format($amount, 2, '.', '');

	}

	/** Le rendu partagé des cinq colonnes : même mot, même comportement (`PreaccountingUi::getReferents()`). */
	private function getInvoices(\invoicing\Line $eLine): string {

		return new PreaccountingUi()->getReferents($eLine['cReferent']);

	}

	public function getAccountCell(\structure\Structure $eStructure, \invoicing\Line $eLine, array $accountLabels, string $from, bool $filtered): string {

		return '<div class="purchase-accounts-account" id="purchase-account-'.$eLine['id'].'">'.$this->getAccountContent($eStructure, $eLine, $accountLabels, $from, $filtered).'</div>';

	}

	/**
	 * ⚠️ L'action réécrit ce contenu et non la cellule : la cellule porte sa place dans la grille, et
	 * la remplacer la lui ferait perdre au premier geste.
	 */
	public function getAccountContent(\structure\Structure $eStructure, \invoicing\Line $eLine, array $accountLabels, string $from, bool $filtered): string {

		$state = PurchaseLib::getState($eLine);

		// Un rang qui n'a rien à lire porte le champ lui-même, et ni marque ni bouton : la cellule est
		// le geste. Même forme qu'aux ventes, dont c'est le seul mode (`SaleAccountUi::getAccountField()`).
		if($state === PurchaseLib::TO_CHOOSE) {
			return $this->getAccountField($eStructure, $eLine, $from, $filtered);
		}

		// Le compte retenu est l'état normal du rang et ne porte rien : seul le compte proposé se marque
		return match($state) {
			PurchaseLib::SETTLED => $this->getAccountValue($eLine['accountNumber'], $accountLabels),
			PurchaseLib::PROPOSED => $this->getAccountValue($eLine['proposal']['accountNumber'], $accountLabels).' <span class="badge badge-accounting">'.s("Proposé").'</span>',
		};

	}

	/**
	 * Le compte d'un rang que rien n'éclaire, saisi sur place.
	 *
	 * ⚠️ En lecture seule ou sur un exercice clos, le champ cède la place à un énoncé : une cellule
	 * vide se lirait comme une donnée qui n'a pas chargé, alors que les autres rangs en portent une.
	 * Le droit et l'état de l'exercice sont lus par les **mêmes méthodes** que la route qui écrit.
	 */
	private function getAccountField(\structure\Structure $eStructure, \invoicing\Line $eLine, string $from, bool $filtered): string {

		if($eStructure->canManageAccounting() === FALSE or $eStructure['eFinancialYear']->acceptAccountingWrite() === FALSE) {
			return '<span class="color-muted">'.s("à choisir").'</span>';
		}

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/preaccounting/purchase:doChooseAccount', $eStructure), [
			'class' => 'purchase-accounts-field',
		]);

			// La ligne seule : le serveur retrouve le couple par elle sur la liste qu'il relit, et écrit
			// dessus tout entier. La même portée que le bouton d'acceptation, et la même relecture.
			$h .= $form->hidden('line', $eLine['id']);
			// ⚠️ Sans le mois, la portée retombe sur le début d'exercice et l'écriture déborde le tableau
			$h .= $form->hidden('from', $from);
			// L'état du filtre voyage explicitement : la réponse repeint la tête du tableau, et sans lui
			// elle éteindrait le filtre que l'utilisateur a allumé.
			$h .= $form->hidden('decision', $filtered ? '1' : '');

			$h .= $this->getAccountAutocomplete($form);

		$h .= $form->close();

		return $h;

	}

	/**
	 * ⚠️ Le describer est celui de `invoicing\Line`, que le panneau emploie déjà : les quatre classes
	 * ouvertes à un achat y vivent, et une seconde construction du même champ divergerait à la
	 * première classe ajoutée.
	 *
	 * ⚠️ Le choix vaut envoi, par l'événement `autocompleteSelect` et non par
	 * `data-autocomplete-select` à « submit » : ce mode-là envoie aussi bien un choix qu'un
	 * effacement, la croix passant par le même chemin (`form.js:1052-1064`). Le délégué du paquet
	 * porte la distinction (`preaccounting.js`), et il sert les deux écrans.
	 */
	private function getAccountAutocomplete(\util\FormUi $form): string {

		return $form->dynamicField(
			new \invoicing\Line(['account' => new \account\Account(), 'accountNumber' => NULL]),
			'accountNumber',
			function($d) {

				$d->label = NULL;
				// Court, parce qu'il n'est jamais rendu en entier dans une colonne de tableau
				$d->placeholder = s("Numéro de compte…");
				$d->attributes['data-preaccounting-account'] = 'inline';

			}
		);

	}

	private function getAccountValue(string $accountNumber, array $accountLabels): string {

		$h = '<span class="mono">'.encode($accountNumber).'</span>';

		$label = $this->getAccountLabel($accountLabels, $accountNumber);

		if($label !== '') {
			$h .= ' <span class="color-muted">'.encode($label).'</span>';
		}

		return $h;

	}

	/**
	 * La colonne des gestes : tous les contrôles de l'écran s'y ressemblent, et aucun ne porte de donnée.
	 *
	 * Une ligne proposée porte « Accepter » à côté de la roue, une ligne réglée ne porte que la roue, et
	 * une ligne à choisir ne porte rien, son geste étant le champ de la cellule du compte. « Accepter »
	 * est en contour bien qu'il écrive, comme à l'étape des natures : il se répète sur chaque rang, au
	 * milieu d'autres qui attendent leur compte, et seul le geste de masse de la barre est plein.
	 */
	public function getActions(\structure\Structure $eStructure, \invoicing\Line $eLine, string $from, bool $filtered = FALSE): string {

		// Les actions de cet écran valident canManageAccounting, alors que la page s'ouvre sur
		// canObserveAccounting : sans cette garde, un rôle en lecture voit des gestes que l'action
		// refusera. Même forme qu'aux ventes, SaleUi::list().
		if($eStructure->canManageAccounting() === FALSE) {
			return '';
		}

		// La lecture qui décide du bouton est celle qui décide du décompte et de la présence de
		// l'étape : PurchaseLib::getWithoutAccount() retient exactement les rangs non SETTLED.
		//
		// TO_CHOOSE ne porte plus rien : son geste est le champ posé dans la cellule du compte, et un
		// bouton qui ouvrirait le même panneau ferait deux chemins pour une seule décision.
		$content = match(PurchaseLib::getState($eLine)) {
			PurchaseLib::SETTLED, PurchaseLib::TO_CHOOSE => '',
			PurchaseLib::PROPOSED => $this->getAcceptButton($eStructure, $eLine, $from, $filtered),
		};

		$content .= $this->getMenu($eStructure, $eLine);

		// Le conteneur ne se rend que s'il a de quoi contenir : vide, il laisse une gouttière dans la
		// colonne, que le rang voisin ne porte pas.
		if($content === '') {
			return '';
		}

		$h = '<div class="purchase-accounts-actions">'.$content.'</div>';

		return $h;

	}

	/**
	 * Un formulaire et non un lien : le bouton écrit, et passe par LineLib::updateCollection(), le
	 * seul point où la nature s'apprend quel que soit l'écran qui y mène.
	 *
	 * ⚠️ Le compte n'est pas posté : le clic n'envoie que l'intention d'accepter, le serveur relit la
	 * proposition. Une proposition affichée puis périmée par un geste voisin serait sinon réécrite
	 * telle quelle sur tout le couple.
	 */
	private function getAcceptButton(\structure\Structure $eStructure, \invoicing\Line $eLine, string $from, bool $filtered): string {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/preaccounting/purchase:doAcceptAccount', $eStructure));
			$h .= $form->hidden('line', $eLine['id']);
			// ⚠️ Sans le mois, la portée retombe sur le début d'exercice et le clic ne règle plus
			// qu'une ligne du couple au lieu de toutes celles que l'écran montre
			$h .= $form->hidden('from', $from);
			// L'état du filtre voyage explicitement, comme `origin` ailleurs dans le dépôt : la réponse
			// repeint la tête du tableau, et sans lui elle éteindrait le filtre que l'utilisateur a allumé.
			$h .= $form->hidden('decision', $filtered ? '1' : '');
			$h .= '<button type="submit" class="btn btn-sm btn-outline-primary">'.s("Accepter").'</button>';
		$h .= $form->close();

		return $h;

	}

	/** La même portée que le bouton, sans quoi un couple se retrouverait à cheval sur deux comptes. */
	private function getChooseUrl(\structure\Structure $eStructure, \invoicing\Line $eLine): string {

		$url = \structure\StructureUi::urlConnected('/invoicing/line:updateAccountNumber', $eStructure);

		foreach($eLine['cLineCouple'] as $eLineCouple) {
			$url .= '&ids[]='.$eLineCouple['id'];
		}

		return $url;

	}

	private function getAccountLabel(array $accountLabels, string $accountNumber): string {

		return $accountLabels[$accountNumber] ?? '';

	}

	/**
	 * Tout ce qui n'est pas le geste attendu de la ligne. La roue ne se rend que si elle a de quoi
	 * cacher : une ligne sans proposition n'a ni autre compte ni compte à changer.
	 */
	private function getMenu(\structure\Structure $eStructure, \invoicing\Line $eLine): string {

		$items = '';

		if(PurchaseLib::getState($eLine) === PurchaseLib::SETTLED) {

			$items .= '<a href="'.$this->getChooseUrl($eStructure, $eLine).'" class="dropdown-item">'.s("Changer le compte…").'</a>';

		} else if(PurchaseLib::getState($eLine) !== PurchaseLib::TO_CHOOSE) {

			$items .= '<a href="'.$this->getChooseUrl($eStructure, $eLine).'" class="dropdown-item">'.s("Choisir un autre compte…").'</a>';

		}

		if($items === '') {
			return '';
		}

		// purchase-accounts-menu borne cette liste à la largeur de l'écran
		return \main\DesignUi::getGear($items, \invoicing\LineUi::getName($eLine['invoicing'], $eLine), 'btn-sm', listClass: 'purchase-accounts-menu');

	}

}
?>
