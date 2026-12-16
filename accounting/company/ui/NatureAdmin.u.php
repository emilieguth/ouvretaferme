<?php
namespace company;

/**
 * La veille de l'équipe sur les natures des achats, rendue dans Statistiques > Comptabilité > Numéros de
 * compte. Les structures n'y paraissent que par leur numéro.
 */
class NatureAdminUi {

	const URL = '/company/admin/nature';

	public function getWatch(array $watch): string {

		$h = '<div id="company-nature-watch">';

			if($watch['classified'] === 0) {

				$h .= \main\DesignUi::getBlockEmpty(
					s("Aucun article n'a encore été classé"),
					s("Les articles des factures reçues se classent à mesure que les structures en importent.")
				);

			} else {

				$h .= $this->getSummary($watch);

				foreach(DictionaryItemLib::WATCH_LISTS as $list) {
					$h .= $this->getWatchList($list, $watch[$list]);
				}

			}

		$h .= '</div>';

		return $h;

	}

	// Le CSS et le JS des cases et de la recherche de nature : ni la page des statistiques ni le panneau ne
	// les chargent
	protected static function loadAssets(): void {

		\Asset::css('util', 'form.css');
		\Asset::css('company', 'company.css');
		\Asset::js('company', 'natureAdmin.js');

	}

	// Une liste vide garde sa place, qu'une décision de l'équipe peut remplir sans recharger la carte
	public function getWatchList(string $list, array $values): string {

		// Le bloc des désaccords porte lui-même l'identifiant, que le filtre repeint
		if($list === 'disagreements' and $values['all'] > 0) {
			return $this->getDisagreementsBlock('watch', $values, TRUE);
		}

		$h = '<div id="company-nature-watch-'.$list.'">';

			if($list !== 'disagreements' and $values['count'] > 0) {
				$h .= $this->getList($list, $values, TRUE);
			}

		$h .= '</div>';

		return $h;

	}

	public function getSummary(array $watch): string {

		$h = '<ul class="util-summarize" id="company-nature-summary">';

			$h .= '<li>';
				$h .= '<div>';
					$h .= '<h5>'.s("Articles classés").'</h5>';
					$h .= '<div>'.\util\TextUi::number($watch['classified'], 0).'</div>';
					$h .= '<div class="util-summarize-muted">'.s("dans la bibliothèque").'</div>';
				$h .= '</div>';
			$h .= '</li>';

			$h .= '<li>';
				$h .= '<div>';
					$h .= '<h5>'.s("Proposés").'</h5>';
					$h .= '<div>'.$this->getRate($watch['proposedRate']).'</div>';
					$h .= '<div class="util-summarize-muted">'.s("à vérifier {value}", ['value' => $this->getRate($watch['toCheckRate'])]).'</div>';
				$h .= '</div>';
			$h .= '</li>';

			$h .= '<li>';
				$h .= '<div>';
					$h .= '<h5>'.s("Natures acceptées sans changement").'</h5>';
					$h .= '<div>'.$this->getRate($watch['acceptedRate']).'</div>';
					$h .= '<div class="util-summarize-muted">'.p("sur {value} jour", "sur {value} jours", DictionaryItemLib::WATCH_DAYS).'</div>';
				$h .= '</div>';
			$h .= '</li>';

			$h .= '<li>';
				$h .= '<div>';
					$h .= '<h5>'.s("Comptes changés après acceptation").'</h5>';
					$h .= '<div>'.$this->getRate($watch['accountChangedRate']).'</div>';
					$h .= '<div class="util-summarize-muted">'.p("sur {value} jour", "sur {value} jours", DictionaryItemLib::WATCH_DAYS).'</div>';
				$h .= '</div>';
			$h .= '</li>';

		$h .= '</ul>';

		return $h;

	}

	// Une part sans geste pour la mesurer ne vaut pas zéro
	protected function getRate(?float $rate): string {

		if($rate === NULL) {
			return '-';
		}

		return \util\TextUi::pc($rate, 1, fixed: TRUE);

	}

	/**
	 * Une des cinq listes : dans la carte, ses premières lignes avec « Voir les N » quand elle en a plus ;
	 * dans son panneau, en entier.
	 */
	public function getList(string $list, array $values, bool $preview, bool $remaining = TRUE): string {

		if($list === 'disagreements') {
			return $this->getDisagreementsBlock($preview ? 'watch' : 'list', $values, $remaining);
		}

		$title = match($list) {
			'accountsChanged' => s("Comptes changés après une nature acceptée"),
			'naturesChanged' => s("Natures changées par article"),
			'generalists' => s("Vendeurs généralistes"),
			'unclassified' => s("Autre, à classer"),
		};

		$h = \main\DesignUi::getTitle(
			'h4',
			$title.' '.\main\DesignUi::getCounter(\util\TextUi::number($values['count'], 0)),
			($preview and $values['count'] > DictionaryItemLib::WATCH_ROWS) ?
				\main\DesignUi::getActionBar('<a href="'.self::URL.':list?list='.$list.'" class="btn btn-sm btn-outline-primary">'.s("Voir les {value}", ['value' => \util\TextUi::number($values['count'], 0)]).'</a>') :
				'',
			$preview ? 'mt-2' : ''
		);

		$h .= '<div class="util-overflow">';
			$h .= match($list) {
				'accountsChanged' => $this->getAccountsChanged($values['cDictionaryItemHistory']),
				'naturesChanged' => $this->getNaturesChanged($values['cDictionaryItemHistory']),
				'generalists' => $this->getGeneralists($values['cDictionaryItem']),
				'unclassified' => $this->getUnclassified($values['cDictionaryItem']),
			};
		$h .= '</div>';

		return $h;

	}

	protected function getAccountsChanged(\Collection $cDictionaryItemHistory): string {

		$plans = DictionaryItemHistoryUi::p('plan')->values;

		$h = '<table class="tr-even tr-hover">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Nature").'</th>';
					$h .= '<th>'.s("Plan").'</th>';
					$h .= '<th>'.s("Compte proposé").'</th>';
					$h .= '<th>'.s("Compte retenu").'</th>';
					$h .= '<th class="text-end">'.s("Structures").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cDictionaryItemHistory as $eDictionaryItemHistory) {

					$h .= '<tr>';
						$h .= '<td>'.NatureUi::getName($eDictionaryItemHistory['natureAfter']).'</td>';
						$h .= '<td>'.$plans[$eDictionaryItemHistory['plan']].'</td>';
						$h .= '<td><span class="mono">'.encode($eDictionaryItemHistory['accountNumberProposed']).'</span></td>';
						$h .= '<td><span class="mono">'.encode($eDictionaryItemHistory['accountNumber']).'</span></td>';
						$h .= '<td class="text-end">'.$eDictionaryItemHistory['structures'].'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getNaturesChanged(\Collection $cDictionaryItemHistory): string {

		$h = '<table class="tr-even tr-hover">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Article").'</th>';
					$h .= '<th class="hide-xs-down">'.s("Vendeur").'</th>';
					$h .= '<th>'.s("Proposé").'</th>';
					$h .= '<th>'.s("Retenu").'</th>';
					$h .= '<th class="text-end">'.s("Structures").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cDictionaryItemHistory as $eDictionaryItemHistory) {

					$h .= '<tr>';
						$h .= '<td>';
							$h .= $this->getItemLink($eDictionaryItemHistory['item']);
							$h .= '<div class="hide-sm-up util-annotation">'.encode($eDictionaryItemHistory['item']['sellerName']).'</div>';
						$h .= '</td>';
						$h .= '<td class="hide-xs-down">'.encode($eDictionaryItemHistory['item']['sellerName']).'</td>';
						$h .= '<td>'.NatureUi::getName($eDictionaryItemHistory['natureBefore']).'</td>';
						$h .= '<td>'.NatureUi::getName($eDictionaryItemHistory['natureAfter']).'</td>';
						$h .= '<td class="text-end">'.$eDictionaryItemHistory['structures'].'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les désaccords des réponses, dans la carte (`watch`) ou dans le panneau (`list`) : le filtre
	 * « À trancher » ou « Tout », et pour chaque article une case par fournisseur de `$values['suppliers']`
	 * et « Autre nature… ». Sans `util-overflow`, qui couperait la liste de la recherche au bord du tableau.
	 */
	public function getDisagreementsBlock(string $origin, array $values, bool $remaining): string {

		self::loadAssets();

		$h = '<div id="company-nature-'.$origin.'-disagreements">';

			$h .= \main\DesignUi::getTitle(
				'h4',
				s("Désaccords des modèles"),
				$origin === 'watch' ? $this->getDisagreementsAction($remaining, $values['count']) : '',
				$origin === 'watch' ? 'mt-2' : ''
			);

			$url = self::URL.':disagreements?origin='.$origin;

			// Le compteur porte l'identifiant par lequel la réponse d'une décision le réécrit : il passe dans le libellé
			$options = \main\DesignUi::getFilterOption(s("À trancher").' '.$this->getDisagreementsCounter($origin, 'remaining', $values['remaining']), ['data-ajax' => $url, 'data-ajax-method' => 'get'], $remaining);
			$options .= \main\DesignUi::getFilterOption(s("Tout").' '.$this->getDisagreementsCounter($origin, 'all', $values['all']), ['data-ajax' => $url.'&remaining=0', 'data-ajax-method' => 'get'], $remaining === FALSE);

			$h .= \main\DesignUi::getFilterOptions($options, 'mb-2');

			$cDictionaryItem = $values['cDictionaryItem'];

			if($cDictionaryItem->empty()) {
				$h .= '<div class="util-empty">'.s("Aucun désaccord à trancher").'</div>';
			} else {

				$h .= '<div class="util-table util-table-even util-table-hover company-nature-disagreements" style="--company-nature-suppliers: '.count($values['suppliers']).'">';

					$h .= '<div class="util-table-head hide-sm-down">';
						$h .= '<div>'.s("Article").'</div>';
						$h .= '<div class="hide-md-down">'.s("Vendeur").'</div>';
						foreach($values['suppliers'] as $supplier) {
							$h .= '<div>'.self::getSupplierName($supplier).'</div>';
						}
						$h .= '<div>'.s("Autre").'</div>';
					$h .= '</div>';

					foreach($cDictionaryItem as $eDictionaryItem) {
						$h .= $this->getDisagreement($origin, $values['suppliers'], $eDictionaryItem);
					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * « Voir les N » de la carte, qui compte ce que montre le filtre et l'ouvre sur la liste entière. Sous
	 * « À trancher », une décision change ce compte et repeint le bouton ; sous « Tout », elle ne le change
	 * pas, sauf l'annulation d'un article dont les réponses s'accordent, que le filtre suivant recompte.
	 */
	public function getDisagreementsAction(bool $remaining, int $count): string {

		return \main\DesignUi::getActionBar(
			($count > DictionaryItemLib::WATCH_ROWS) ? '<a href="'.self::URL.':list?list=disagreements'.($remaining ? '' : '&remaining=0').'" class="btn btn-sm btn-outline-primary">'.s("Voir les {value}", ['value' => \util\TextUi::number($count, 0)]).'</a>' : '',
			attributes: $remaining ? ['id' => 'company-nature-watch-disagreements-action'] : []
		);

	}

	public function getDisagreementsCounter(string $origin, string $filter, int $count): string {
		return \main\DesignUi::getCounter(\util\TextUi::number($count, 0), attributes: ['id' => 'company-nature-'.$origin.'-disagreements-'.$filter]);
	}

	/**
	 * Une ligne de la liste, une case par fournisseur de `$suppliers`, lue dans `ranking` par son nom. La case
	 * de la nature tranchée est allumée, la recliquer annule la décision, et cliquer une autre case la remplace
	 * (R33). Une nature tranchée hors des réponses prend la place de « Autre nature… ».
	 */
	public function getDisagreement(string $origin, array $suppliers, DictionaryItem $eDictionaryItem, bool $searching = FALSE): string {

		$decided = $eDictionaryItem['natureDecided'];
		$natures = self::getNatures($eDictionaryItem);

		$h = '<div class="util-table-row'.($searching ? ' company-nature-searching' : '').'" id="company-nature-'.$origin.'-disagreement-'.$eDictionaryItem['id'].'">';

			$h .= '<div class="company-nature-article">';
				$h .= $this->getItemLink($eDictionaryItem);
				$h .= '<div class="util-annotation hide-lg-up">'.encode($eDictionaryItem['sellerName']).'</div>';
				$h .= $this->getSharedDiverging($eDictionaryItem);
			$h .= '</div>';
			$h .= '<div class="hide-md-down">'.encode($eDictionaryItem['sellerName']).'</div>';

			// Des réponses qui se seraient accordées après la décision n'allument qu'une case
			$lit = FALSE;

			foreach($suppliers as $supplier) {

				$h .= '<div class="company-nature-supplier">';
					$h .= '<div class="util-annotation hide-md-up">'.self::getSupplierName($supplier).'</div>';

					if(isset($natures[$supplier])) {
						$h .= $this->getPick($origin, $eDictionaryItem, $natures[$supplier], $lit === FALSE);
						$lit = ($lit or $natures[$supplier] === $decided);
					}

				$h .= '</div>';

			}

			$h .= '<div class="company-nature-other">';
				$h .= '<div class="util-annotation hide-md-up">'.s("Autre").'</div>';

				if($searching) {
					$h .= $this->getOtherLink($origin, $eDictionaryItem, TRUE);
					$h .= $this->getSearch($origin, $eDictionaryItem);
				} else if(
					$decided !== NULL and
					in_array($decided, $natures, TRUE) === FALSE
				) {
					$h .= $this->getPick($origin, $eDictionaryItem, $decided);
				} else {
					$h .= $this->getOtherLink($origin, $eDictionaryItem);
				}

			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Les natures de `ranking` par fournisseur.
	 *
	 * @return array<string, string>
	 */
	protected static function getNatures(DictionaryItem $eDictionaryItem): array {

		return array_column($eDictionaryItem['ranking'] ?? [], 'nature', 'supplier');

	}

	// Le fournisseur se nomme par sa valeur en base, que le code ne connaît pas
	protected static function getSupplierName(string $supplier): string {
		return encode(ucfirst($supplier));
	}

	// Une case : allumée, elle annule la décision ; éteinte, elle tranche pour sa nature
	protected function getPick(string $origin, DictionaryItem $eDictionaryItem, string $nature, bool $canBeChosen = TRUE): string {

		$chosen = ($canBeChosen and $nature === $eDictionaryItem['natureDecided']);

		$h = '<a data-ajax="'.self::URL.($chosen ? ':doUndecide' : ':doDecide').'" post-id="'.$eDictionaryItem['id'].'" post-origin="'.$origin.'"';
			if($chosen === FALSE) {
				$h .= ' post-nature-decided="'.encode($nature).'"';
			}
			$h .= ' data-optimistic class="btn btn-sm btn-outline-primary company-nature-pick'.($chosen ? ' btn-chosen' : '').'">';
			$h .= NatureUi::getName($nature);
		$h .= '</a>';

		return $h;

	}

	// Caché pendant que la recherche est ouverte, qui le rend en se refermant sans choix (`natureAdmin.js`)
	protected function getOtherLink(string $origin, DictionaryItem $eDictionaryItem, bool $hidden = FALSE): string {
		return '<a data-ajax="'.self::URL.':search?id='.$eDictionaryItem['id'].'&origin='.$origin.'" data-ajax-method="get"'.($hidden ? ' hidden' : '').'>'.s("Autre nature…").'</a>';
	}

	// La recherche d'une autre nature, ouverte à la place de « Autre nature… » : choisir tranche aussitôt
	protected function getSearch(string $origin, DictionaryItem $eDictionaryItem): string {

		$form = new \util\FormUi();

		$h = $form->openAjax(self::URL.':doDecide', [
			'class' => 'company-nature-search',
			'onrender' => 'CompanyNatureAdmin.focusSearch(this);',
		]);
			$h .= $form->hidden('id', $eDictionaryItem);
			$h .= $form->hidden('origin', $origin);
			$h .= $form->dynamicField(new DictionaryItem(['id' => $eDictionaryItem['id'], 'natureDecided' => NULL]), 'natureDecided', function(\PropertyDescriber $d) {
				$d->label = NULL;
			});
		$h .= $form->close();

		return $h;

	}

	/**
	 * Les natures que « Autre nature… » propose pour la saisie, dans l'ordre de leur nom. La recherche porte
	 * sur le nom tel que l'équipe le lit, donc ici, sans tenir compte des accents ni de la casse.
	 */
	public function getNatureResults(array $natures, string $query): array {

		$names = [];

		foreach($natures as $nature) {
			$names[$nature] = toFqn(NatureUi::getName($nature), ' ');
		}

		$search = toFqn($query, ' ');
		$names = array_filter($names, fn(string $name) => str_contains($name, $search));

		asort($names);

		return array_map(
			fn(string $nature) => (DictionaryItemUi::p('natureDecided')->autocompleteResults)($nature),
			array_keys($names)
		);

	}

	// R37 : un parc formé après la décision ne la défait pas, il se signale
	protected function getSharedDiverging(DictionaryItem $eDictionaryItem): string {

		if(
			$eDictionaryItem['natureDecided'] === NULL or
			$eDictionaryItem['natureShared'] === NULL or
			$eDictionaryItem['natureShared'] === $eDictionaryItem['natureDecided']
		) {
			return '';
		}

		return '<div class="util-annotation">'.s("Le parc retient « {value} ».", ['value' => NatureUi::getName($eDictionaryItem['natureShared'])]).'</div>';

	}

	protected function getGeneralists(\Collection $cDictionaryItem): string {

		$h = '<table class="tr-even tr-hover">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Vendeur").'</th>';
					$h .= '<th class="hide-xs-down">'.s("SIREN").'</th>';
					$h .= '<th class="text-end">'.s("Natures").'</th>';
					$h .= '<th class="text-end">'.s("Articles").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cDictionaryItem as $eDictionaryItem) {

					$h .= '<tr>';
						$h .= '<td>';
							$h .= encode($eDictionaryItem['sellerName']);
							$h .= '<div class="hide-sm-up util-annotation mono">'.encode($eDictionaryItem['siren']).'</div>';
						$h .= '</td>';
						$h .= '<td class="hide-xs-down"><span class="mono">'.encode($eDictionaryItem['siren']).'</span></td>';
						$h .= '<td class="text-end">'.$eDictionaryItem['natures'].'</td>';
						$h .= '<td class="text-end">'.$eDictionaryItem['items'].'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getUnclassified(\Collection $cDictionaryItem): string {

		$h = '<table class="tr-even tr-hover">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Article").'</th>';
					$h .= '<th class="hide-xs-down">'.s("Vendeur").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cDictionaryItem as $eDictionaryItem) {

					$h .= '<tr>';
						$h .= '<td>';
							$h .= $this->getItemLink($eDictionaryItem);
							$h .= '<div class="hide-sm-up util-annotation">'.encode($eDictionaryItem['sellerName']).'</div>';
						$h .= '</td>';
						$h .= '<td class="hide-xs-down">'.encode($eDictionaryItem['sellerName']).'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getItemLink(DictionaryItem $eDictionaryItem): string {
		return '<a href="'.self::URL.'?id='.$eDictionaryItem['id'].'">'.encode($eDictionaryItem['itemName']).'</a>';
	}

	public function getListPanel(string $list, array $values, bool $remaining): \Panel {

		return new \Panel(
			id: 'panel-company-nature-list',
			title: s("Numéros de compte"),
			body: $this->getList($list, $values, FALSE, $remaining),
		);

	}

	public function getSheetPanel(DictionaryItem $eDictionaryItem, array $suppliers): \Panel {

		return new \Panel(
			id: 'panel-company-nature',
			title: encode($eDictionaryItem['itemName']),
			subTitle: encode($eDictionaryItem['sellerName']).' · '.s("SIREN {value}", ['value' => '<span class="mono">'.encode($eDictionaryItem['siren']).'</span>']),
			body: $this->getSheet($eDictionaryItem, $suppliers),
		);

	}

	public function getSheet(DictionaryItem $eDictionaryItem, array $suppliers): string {

		self::loadAssets();

		$h = '<div id="company-nature-sheet">';

			$h .= \main\DesignUi::getTitle('h3', s("Ce que les modèles ont répondu"));

			$natures = self::getNatures($eDictionaryItem);

			$h .= '<dl class="util-presentation util-presentation-2">';
				foreach($suppliers as $supplier) {
					$h .= '<dt>'.self::getSupplierName($supplier).'</dt>';
					$h .= '<dd>'.$this->getAnswer($natures[$supplier] ?? NULL).'</dd>';
				}
			$h .= '</dl>';

			$h .= \main\DesignUi::getTitle('h3', s("Nature"), class: 'mt-2');

			// Une nature retirée sans autre voix en attente se lit seule : plus rien ne s'approche du parc
			if($eDictionaryItem['natureRemoved'] === NULL) {
				$h .= '<div>'.$this->getProposed($eDictionaryItem).'</div>';
			} else {

				if($eDictionaryItem['proposed']['nature'] !== NULL or $eDictionaryItem['retainedMost'] > 0) {
					$h .= '<div class="mb-1">'.$this->getProposed($eDictionaryItem).'</div>';
				}

				$h .= '<div>'.$this->getRemoved($eDictionaryItem).'</div>';

			}

			if($eDictionaryItem['hasAccounts']) {

				$plans = DictionaryItemHistoryUi::p('plan')->values;

				$h .= \main\DesignUi::getTitle('h3', s("Le compte dans chaque plan"), class: 'mt-2');

				$h .= '<dl class="util-presentation util-presentation-2">';

					foreach($eDictionaryItem['accounts'] as $plan => $accounts) {
						$h .= '<dt>'.$plans[$plan].'</dt>';
						$h .= '<dd>'.implode(' '.s("ou").' ', array_map(fn(string $account) => '<span class="mono">'.encode($account).'</span>', $accounts)).'</dd>';
					}

				$h .= '</dl>';

			}

			$h .= $this->getDecisions($eDictionaryItem['cDictionaryItemHistory']);

			$cDictionaryItemStructure = $eDictionaryItem['cDictionaryItemStructure'];

			if($cDictionaryItemStructure->notEmpty()) {

				$h .= \main\DesignUi::getTitle('h3', s("Ce que les structures ont retenu").' '.\main\DesignUi::getCounter($cDictionaryItemStructure->count()), class: 'mt-2');

				$h .= '<table class="tr-even">';

					$h .= '<thead>';
						$h .= '<tr>';
							$h .= '<th>'.s("Structure").'</th>';
							$h .= '<th>'.s("Date").'</th>';
							$h .= '<th>'.s("Nature retenue").'</th>';
						$h .= '</tr>';
					$h .= '</thead>';

					$h .= '<tbody>';

						foreach($cDictionaryItemStructure as $eDictionaryItemStructure) {

							$h .= '<tr>';
								$h .= '<td>'.$this->getStructureLink($eDictionaryItemStructure['structure']).'</td>';
								$h .= '<td>'.\util\DateUi::numeric($eDictionaryItemStructure['updatedAt'], \util\DateUi::DATE).'</td>';
								$h .= '<td>'.NatureUi::getName($eDictionaryItemStructure['nature']).'</td>';
							$h .= '</tr>';

						}

					$h .= '</tbody>';

				$h .= '</table>';

			}

		$h .= '</div>';

		return $h;

	}

	// Chaque geste de l'équipe sur l'article : avant, la nature que les structures se voyaient proposer
	protected function getDecisions(\Collection $cDictionaryItemHistory): string {

		if($cDictionaryItemHistory->empty()) {
			return '';
		}

		$h = \main\DesignUi::getTitle('h3', s("Décisions de l'équipe"), class: 'mt-2');

		$h .= '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th>'.s("Par").'</th>';
					$h .= '<th>'.s("Avant").'</th>';
					$h .= '<th>'.s("Après").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($cDictionaryItemHistory as $eDictionaryItemHistory) {

					$h .= '<tr>';
						$h .= '<td>'.\util\DateUi::numeric($eDictionaryItemHistory['createdAt'], \util\DateUi::DATE).'</td>';
						$h .= '<td>'.\user\UserUi::name($eDictionaryItemHistory['createdBy']).'</td>';
						$h .= '<td>'.($eDictionaryItemHistory['natureBefore'] === NULL ? '<span class="color-muted">'.s("désaccord des modèles").'</span>' : NatureUi::getName($eDictionaryItemHistory['natureBefore'])).'</td>';
						$h .= '<td>'.($eDictionaryItemHistory['natureAfter'] === NULL ? '<span class="color-muted">'.s("décision annulée").'</span>' : NatureUi::getName($eDictionaryItemHistory['natureAfter'])).'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	// Même fiche que les autres listes de structures de l'administration
	protected function getStructureLink(\structure\Structure $eStructure): string {

		$h = '<a href="/structure/admin/?id='.$eStructure['id'].'">';
			$h .= \structure\StructureUi::getAdminName($eStructure);
		$h .= '</a>';

		return $h;

	}

	// Un modèle qui n'a pas encore répondu laisse sa colonne vide
	protected function getAnswer(?string $nature): string {

		if($nature === NULL) {
			return '<span class="color-muted">'.s("pas encore de réponse").'</span>';
		}

		return NatureUi::getName($nature);

	}

	protected function getProposed(DictionaryItem $eDictionaryItem): string {

		$proposed = $eDictionaryItem['proposed'];

		if($proposed['nature'] === NULL) {

			if($eDictionaryItem['retainedMost'] === 0) {
				return '<span class="color-muted">'.s("pas encore").'</span>';
			}

			return '<span class="color-muted">'.s("pas encore, {value} sur les {minimum} qu'il faut", [
				'value' => p("{value} structure l'a retenue", "{value} structures l'ont retenue", $eDictionaryItem['retainedMost']),
				'minimum' => NatureLib::SHARED_MINIMUM,
			]).'</span>';

		}

		$h = '<div class="company-nature-proposed">';
		$h .= '<span>'.NatureUi::getName($proposed['nature']).'</span>';

		if($proposed['origin'] === NatureLib::SHARED) {

			$confirm = s("Les factures suivantes de cet article ne recevront plus cette nature d'office. Les structures qui l'ont retenue elles-mêmes la gardent.");

			$h .= '<a data-ajax="'.self::URL.':doRemove" post-id="'.$eDictionaryItem['id'].'" post-nature-removed="'.encode($proposed['nature']).'" data-confirm="'.$confirm.'" class="btn btn-sm btn-outline-primary">'.s("Retirer la nature").'</a>';

		} else if($proposed['origin'] === NatureLib::DECIDED) {

			// R38 : sur un article tranché, la fiche n'offre que l'annulation, qui rend l'article au parc s'il en
			// a un, sinon au désaccord des modèles
			$h .= '<a data-ajax="'.self::URL.':doUndecide" post-id="'.$eDictionaryItem['id'].'" post-origin="sheet" class="btn btn-sm btn-outline-primary">'.s("Annuler la décision").'</a>';

		}

		$h .= '</div>';

		$h .= '<div class="color-muted">'.match($proposed['origin']) {
			NatureLib::DECIDED => s("tranchée par l'équipe"),
			NatureLib::SHARED => p("retenue par {value} structure", "retenue par {value} structures", $eDictionaryItem['retainedProposed']),
			NatureLib::MODELS => s("accord des modèles"),
		}.'</div>';

		$h .= $this->getSharedDiverging($eDictionaryItem);

		return $h;

	}

	protected function getRemoved(DictionaryItem $eDictionaryItem): string {

		$h = '<span class="util-strikethrough color-muted">'.NatureUi::getName($eDictionaryItem['natureRemoved']).'</span>';
		$h .= ' <a data-ajax="'.self::URL.':doRestore" post-id="'.$eDictionaryItem['id'].'" class="btn btn-sm btn-outline-primary">'.s("Rétablir la nature").'</a>';
		$h .= '<div class="color-muted">'.s("Retirée par l'équipe le {date}", ['date' => \util\DateUi::numeric($eDictionaryItem['natureRemovedAt'], \util\DateUi::DATE)]).'</div>';

		return $h;

	}

}
?>
