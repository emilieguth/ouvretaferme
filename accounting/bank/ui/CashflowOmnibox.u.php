<?php
namespace bank;

/**
 * La recherche des opérations bancaires, en omnibox.
 *
 * Même mécanique que celle du livre journal (`journal\JournalUi::getOmnibox()`) : l'état vit dans
 * l'adresse, chaque critère posé est un jeton qui renvoie vers la page sans lui, et les suggestions
 * sont bâties par le serveur à chaque frappe. La page construit sa recherche sur readQuery() : il n'y
 * a qu'une lecture de l'adresse, et le jeton dit donc toujours ce que fait la liste.
 */
class CashflowOmniboxUi {

	/**
	 * Pourquoi des opérations arrivent par leurs identifiants (`ids`), que leur jeton dit : celles que l'import
	 * en comptabilité n'a pas proposées (`preaccounting\BankUi::urlUnproposed()`), ou celles qu'un import FEC
	 * n'a pas rapprochées parce que le fichier leur donne plusieurs écritures possibles
	 * (`financialYear\ImportUi::getFinishBank()`). Le second lien pose sa raison dans l'adresse ; sans
	 * raison, ou sur une raison inconnue, le jeton dit celle du premier, dont le lien ne la pose pas.
	 */
	const IDS_UNPROPOSED = 'unproposed';
	const IDS_TIES = 'ties';

	/**
	 * Les mois du compte posés en pastilles avant « Autre mois », les plus récents.
	 */
	const MONTHS_SHOWN = 5;

	/**
	 * Les critères à choix courts, posés en puces.
	 */
	const CHIPS = ['type', 'status', 'proof', 'reconciliationStatus', 'annotated'];

	/**
	 * Les critères que l'omnibox porte en jetons.
	 *
	 * `id`, `ids` et `import` ne sont jamais proposés à la frappe : ils arrivent par un lien (« voir
	 * l'opération bancaire », les opérations que l'import en comptabilité n'a pas pu proposer, un
	 * import), et le jeton est ce qui permet de comprendre pourquoi la liste est réduite, puis de
	 * retirer le filtre.
	 */
	public function getCriteria(): array {
		return ['periodStart', 'periodEnd', 'memo', 'annotation', 'annotated', 'amount', 'type', 'status', 'reconciliationStatus', 'proof', 'id', 'ids', 'import'];
	}

	/**
	 * Ce que l'adresse porte et que l'omnibox traverse sans jeton.
	 *
	 * `payment` et `month` tiennent le mode « choisir l'opération d'un règlement » : sans eux, un
	 * filtre posé dans ce mode en ferait sortir. `idsReason` garde le libellé du jeton `ids` quand un
	 * autre jeton est posé ou retiré. `date` et `fitid` sont lus par la recherche mais posés par aucun
	 * lien du produit. Le compte bancaire n'y est pas : présent dans l'adresse, il
	 * réécrit la vue du membre (`MemberLib::setViewCached()`), ce qu'un simple filtre ne doit pas faire.
	 */
	public function getContext(): array {
		return ['year', 'sort', 'margin', 'payment', 'month', 'date', 'fitid', 'idsReason'];
	}

	/**
	 * La famille d'un critère, lue sur sa valeur et non sur le seul paramètre.
	 *
	 * « Écritures comptables » et « Opérations supprimées » écrivent la même clé `status`, que la
	 * recherche ne lit qu'une fois (`CashflowLib::applySearch()`) : ils s'excluent, et c'est la valeur
	 * qui dit à quelle famille appartient le jeton. D'où une méthode, là où le livre journal tient une
	 * table indexée par paramètre.
	 */
	public function getGroup(string $criterion, bool $isCashReceipts, ?string $value = NULL): string {

		return match($criterion) {
			'period' => s("Période"),
			'periodStart' => s("Début"),
			'periodEnd' => s("Fin"),
			'memo' => s("Libellé"),
			'annotation', 'annotated' => s("Annotation"),
			'amount' => s("Montant"),
			'type' => s("Mouvement"),
			'status' => ($value === Cashflow::DELETED) ? s("État") : ($isCashReceipts ? s("Écritures") : s("Écritures comptables")),
			'reconciliationStatus' => s("Rapprochement"),
			'proof' => s("Justificatif"),
			'id' => s("Opération bancaire"),
			'ids' => $isCashReceipts ? s("Import dans le livre") : s("Import en comptabilité"),
			'import' => s("Import"),
		};

	}

	/**
	 * La requête découpée en ce que l'omnibox affiche en jetons et ce qu'elle traverse.
	 *
	 * ⚠️ C'est aussi la lecture de la page : `page/cashflow.p.php` construit sa recherche sur ces
	 * filtres et non sur `GET()`. Deux lectures de la même adresse finissent par diverger, et un jeton
	 * qui annonce un filtre que la recherche n'applique pas (ou l'inverse, une liste filtrée sans
	 * jeton pour le retirer) laisse le décompte mentir sans rien dire. Les valeurs non scalaires sont
	 * écartées, le contexte voyageant en corps de requête vers la source de suggestions, qui ne sait
	 * poser qu'une chaîne par clé.
	 */
	public function readQuery(array $input): array {

		$input = array_filter($input, fn($value) => is_scalar($value));

		$context = array_intersect_key($input, array_flip($this->getContext()));

		$filters = [];

		foreach(array_intersect_key($input, array_flip($this->getCriteria())) as $criterion => $value) {

			$value = $this->readCriterion($criterion, (string)$value);

			if($value !== NULL) {
				$filters[$criterion] = $value;
			}

		}

		return [$context, $filters];

	}

	/**
	 * La valeur d'un critère telle que la recherche l'appliquera, ou NULL si elle ne s'applique pas.
	 *
	 * `id` et `import` désignent un élément : leur existence ne se tranche pas ici, c'est la page qui
	 * les charge, et get() écarte le jeton d'un élément introuvable.
	 */
	private function readCriterion(string $criterion, string $value): ?string {

		if(trim($value) === '') {
			return NULL;
		}

		return match($criterion) {

			'periodStart', 'periodEnd' => Cashflow::filter($value, 'date'),

			// Un montant nul ne filtre rien, et la recherche le cherche dans les deux sens : le signe
			// ne dit rien, et le garder ferait bouger la fourchette sans tolérance sous le même jeton.
			// `1e400` est numérique mais vaut INF, que la conversion en chaîne ne sait pas relire.
			'amount' => (is_numeric($value) and is_finite((float)$value) and (float)$value !== 0.0) ? (string)abs((float)$value) : NULL,

			// `OTHER` n'est posé par aucun lien du produit et n'a pas de libellé à proposer.
			'type' => in_array($value, [Cashflow::DEBIT, Cashflow::CREDIT], TRUE) ? $value : NULL,
			'status' => in_array($value, [Cashflow::WAITING, Cashflow::ALLOCATED, Cashflow::DELETED], TRUE) ? $value : NULL,
			'reconciliationStatus' => in_array($value, [Cashflow::TOTAL, Cashflow::PARTIAL, 'none'], TRUE) ? $value : NULL,
			'annotated' => in_array($value, ['yes', 'no'], TRUE) ? $value : NULL,
			'proof' => in_array($value, ['todo', 'done'], TRUE) ? $value : NULL,

			'id', 'import' => ctype_digit($value) ? $value : NULL,

			// Une liste d'identifiants séparés par des virgules : l'adresse ne porte qu'une chaîne par clé
			'ids' => (preg_match('/^[0-9]+(,[0-9]+)*$/', $value) === 1) ? $value : NULL,

			'memo', 'annotation' => $value,

		};

	}

	/**
	 * L'adresse de la page avec un critère posé ou retiré.
	 *
	 * Les changements passent devant les filtres, qui passent devant le contexte : c'est ce qui permet
	 * à la suggestion de montant d'imposer sa tolérance sur celle que porterait l'adresse.
	 */
	public function getUrl(\structure\Structure $eStructure, array $context, array $filters, array $changes): string {

		$query = array_filter($changes + $filters + $context, fn($value) => $value !== NULL);

		return \structure\StructureUi::urlBankOperations($eStructure).'?'.http_build_query($query);

	}

	/**
	 * Les critères qui ne prennent pas de saisie, et le libellé de chacune de leurs valeurs.
	 *
	 * Une seule source pour le déroulant et pour le jeton. Sans comptabilité tenue dans Ouvretaferme,
	 * aucune opération n'a d'écriture : « Écritures comptables » se réduit à « Valide », comme le
	 * faisait le formulaire de recherche.
	 */
	public function getChoices(\structure\Structure $eStructure): array {

		$statuses = CashflowUi::p('status')->values;

		if($eStructure->usesAccounting() === FALSE) {
			unset($statuses[Cashflow::ALLOCATED]);
			$statuses[Cashflow::WAITING] = s("Valide");
		} else if($eStructure['eFinancialYear']->isCashReceipts()) {
			$statuses[Cashflow::WAITING] = s("Sans écriture");
			$statuses[Cashflow::ALLOCATED] = s("Avec écriture");
		}

		$statuses[Cashflow::DELETED] = s("Opérations supprimées");

		$choices = [
			'type' => ($eStructure->usesAccounting() and $eStructure['eFinancialYear']->isCashReceipts()) ?
				[Cashflow::DEBIT => s("Sortie"), Cashflow::CREDIT => s("Entrée")] :
				[Cashflow::DEBIT => s("Débit"), Cashflow::CREDIT => s("Crédit")],
			'status' => $statuses,
			'reconciliationStatus' => [
				Cashflow::TOTAL => s("Opérations rapprochées"),
				Cashflow::PARTIAL => s("Opérations partiellement rapprochées"),
				'none' => s("Opérations non rapprochées"),
			],
			'annotated' => [
				'yes' => s("Opérations annotées"),
				'no' => s("Opérations non annotées"),
			],
		];

		if($eStructure->canProof()) {
			$choices['proof'] = [
				'todo' => s("Opérations à justifier"),
				'done' => s("Opérations justifiées"),
			];
		}

		return $choices;

	}

	public function get(
		\structure\Structure $eStructure,
		array $context,
		array $filters,
		BankAccount $eBankAccount,
		Cashflow $eCashflow,
		Import $eImport,
		int $count,
		string $idsReason
	): string {

		// Un élément introuvable n'est pas appliqué par la recherche : le porter en jeton annoncerait
		// un filtre pendant que la liste reste entière.
		foreach(['id' => $eCashflow, 'import' => $eImport] as $criterion => $element) {
			if($element->empty()) {
				unset($filters[$criterion]);
			}
		}

		$tokens = [];
		$isCashReceipts = ($eStructure->usesAccounting() and $eStructure['eFinancialYear']->isCashReceipts());

		foreach($this->getLabels($eStructure, $filters, $eCashflow, $eImport, $idsReason) as [$criterion, $label, $removed]) {

			$tokens[] = [
				'group' => $this->getGroup($criterion, $isCashReceipts, $filters[$criterion] ?? NULL),
				'value' => $criterion.':'.($filters[$criterion] ?? ''),
				'label' => $label,
				'url' => $this->getUrl($eStructure, $context, $filters, array_fill_keys($removed, NULL)),
			];

		}

		return \main\OmniboxUi::get(
			suggestionsUrl: '/bank/cashflow:query',
			// Le compte voyage à côté des filtres et non dans le contexte : la source de suggestions n'a
			// pas de chemin, et sans lui elle retomberait sur le dernier compte que le membre a ouvert,
			// qui n'est pas forcément celui de l'onglet d'où il tape.
			suggestionsBody: ['structure' => $eStructure['id'], 'bankAccount' => $eBankAccount['id']] + $filters + $context,
			tokens: $tokens,
			placeholder: s("Libellé, montant, période..."),
			count: p("{value} opération", "{value} opérations", $count),
			clear: $filters === [] ? NULL : $this->getUrl($eStructure, $context, [], []),
			folded: TRUE,
			chips: array_map(
				fn(array $criterion) => $this->getGroup($criterion[0], $isCashReceipts, $criterion[1]),
				[['period', NULL], ['type', NULL], ['status', NULL], ['proof', NULL], ['reconciliationStatus', NULL], ['annotated', NULL], ['status', Cashflow::DELETED]]
			),
			familyAside: TRUE
		);

	}

	/**
	 * La marque des états qui décident du travail à faire, celle de leur badge dans les listes : ce qui est fait en vert,
	 * ce qui reste à faire en orange, une opération supprimée en rouge. Le reste se pose en puce neutre, comme « Valide »
	 * sans comptabilité tenue dans Ouvretaferme, où aucune opération n'attend d'écriture.
	 */
	private function getTint(string $criterion, string $value, bool $usesAccounting): ?string {

		return match($criterion) {
			'status' => match($value) {
				Cashflow::ALLOCATED => 'badge-success',
				Cashflow::WAITING => $usesAccounting ? 'badge-warning' : NULL,
				Cashflow::DELETED => 'badge-danger',
			},
			'proof' => match($value) {
				'done' => 'badge-success',
				'todo' => 'badge-warning',
			},
			'reconciliationStatus' => match($value) {
				Cashflow::TOTAL => 'badge-success',
				Cashflow::PARTIAL => 'badge-warning',
				'none' => NULL,
			},
			default => NULL,
		};

	}

	/**
	 * Les deux bornes de période n'en font qu'une quand elles couvrent un mois entier, qui est ce que
	 * le déroulant propose : deux jetons pour un geste unique se retirent mal.
	 */
	private function getLabels(\structure\Structure $eStructure, array $filters, Cashflow $eCashflow, Import $eImport, string $idsReason): array {

		$labels = [];

		$periodStart = $filters['periodStart'] ?? NULL;
		$periodEnd = $filters['periodEnd'] ?? NULL;
		$isMonth = (
			$periodStart !== NULL and
			$periodEnd !== NULL and
			$periodStart === date('Y-m-01', strtotime($periodStart)) and
			$periodEnd === date('Y-m-t', strtotime($periodStart))
		);

		$choices = $this->getChoices($eStructure);

		foreach($this->getCriteria() as $criterion) {

			$value = $filters[$criterion] ?? NULL;

			if($value === NULL) {
				continue;
			}

			if($isMonth) {

				if($criterion === 'periodEnd') {
					continue;
				}

				if($criterion === 'periodStart') {
					$labels[] = ['period', \util\DateUi::textual($periodStart, \util\DateUi::MONTH_YEAR), ['periodStart', 'periodEnd']];
					continue;
				}

			}

			$label = match($criterion) {
				'periodStart' => s("À partir du {value}", \util\DateUi::numeric($value, \util\DateUi::DATE)),
				'periodEnd' => s("Jusqu'au {value}", \util\DateUi::numeric($value, \util\DateUi::DATE)),
				'memo' => s("Libellé : {value}", $value),
				'annotation' => s("Annotation : {value}", $value),
				'amount' => s("Montant : {value}", \util\TextUi::money((float)$value)),
				'id' => s("Opération bancaire du {value}", \util\DateUi::numeric($eCashflow['date'], \util\DateUi::DATE)),
				'ids' => match($idsReason) {
					self::IDS_UNPROPOSED => s("Opérations non proposées"),
					self::IDS_TIES => s("Opérations à plusieurs écritures possibles"),
				},
				'import' => s("Import du {value}", \util\DateUi::numeric($eImport['createdAt'], \util\DateUi::DATE)),
				'type', 'reconciliationStatus', 'annotated', 'proof' => $choices[$criterion][$value],
				// Sans comptabilité, « Avec écriture comptable » n'est pas proposé, mais une adresse
				// ancienne peut encore le porter : le jeton dit alors le libellé du describer.
				'status' => $choices['status'][$value] ?? CashflowUi::p('status')->values[$value],
			};

			$labels[] = [$criterion, $label, [$criterion]];

		}

		return $labels;

	}

	/**
	 * Ce que le déroulant propose pour une frappe. Publique parce qu'elle sert la réponse ajax de la
	 * boîte, qui est son seul transport : la liste dépend de ce qui est tapé.
	 *
	 * @param array $months Les premiers jours des mois où le compte porte des opérations, du plus
	 *                      récent au plus ancien.
	 */
	public function getSuggestions(\structure\Structure $eStructure, array $context, array $filters, array $months, string $query): array {

		$needle = toFqn($query);
		$matches = fn(string $label) => ($needle === '' or str_contains(toFqn($label), $needle));

		$suggestions = [];

		$isCashReceipts = ($eStructure->usesAccounting() and $eStructure['eFinancialYear']->isCashReceipts());

		$add = function(string $criterion, string $value, string $label, array $changes = []) use (&$suggestions, $eStructure, $context, $filters, $isCashReceipts) {

			// Un choix en puce déjà posé reste cerné à sa place et mène à la liste sans lui, comme son jeton ; une saisie
			// déjà posée ne se propose plus.
			$isSelected = ((string)($filters[$criterion] ?? '') === $value);

			if($isSelected and in_array($criterion, self::CHIPS, TRUE) === FALSE) {
				return;
			}

			$suggestion = [
				'group' => $this->getGroup($criterion, $isCashReceipts, $value),
				'value' => $criterion.':'.$value,
				'label' => $label,
				'url' => $isSelected ?
					$this->getUrl($eStructure, $context, $filters, [$criterion => NULL]) :
					$this->getUrl($eStructure, $context, $filters, [$criterion => $value] + $changes),
			];

			if($isSelected) {
				$suggestion['selected'] = TRUE;
			}

			$tint = $this->getTint($criterion, $value, $eStructure->usesAccounting());

			if($tint !== NULL) {
				$suggestion['tint'] = $tint;
			}

			$suggestions[] = $suggestion;

		};

		// Ce que la frappe désigne sans ambiguïté vient avant le texte libre, parce que la touche
		// Entrée retient la première suggestion : sur « 25,34 », on cherche un montant avant de
		// chercher un libellé qui contiendrait ces caractères.
		$number = $this->readNumber($query);

		if($number !== NULL) {
			// La tolérance de 1 € que le formulaire proposait, écrite par la suggestion et non lue dans
			// l'adresse : la page lit 0 par défaut, et un `margin=0` explicite l'emporterait sinon.
			$add('amount', (string)$number, \util\TextUi::money($number), ['margin' => '1']);
		}

		// Les mois tiennent sur une rangée de pastilles de calendrier, comme dans la liste des ventes : les plus récents du
		// compte et le mois retenu, puis « Autre mois », qui ouvre tous les autres par année.
		$monthUrls = [];
		$selectedMonth = NULL;

		foreach($months as $month) {

			$monthEnd = date('Y-m-t', strtotime($month));
			$isSelected = (($filters['periodStart'] ?? NULL) === $month and ($filters['periodEnd'] ?? NULL) === $monthEnd);

			if($isSelected) {
				$selectedMonth = substr($month, 0, 7);
			}

			$monthUrls[substr($month, 0, 7)] = $isSelected ?
				$this->getUrl($eStructure, $context, $filters, ['periodStart' => NULL, 'periodEnd' => NULL]) :
				$this->getUrl($eStructure, $context, $filters, ['periodStart' => $month, 'periodEnd' => $monthEnd]);

		}

		array_push($suggestions, ...\main\OmniboxUi::getMonthSuggestions(
			$this->getGroup('period', $isCashReceipts),
			$monthUrls,
			$selectedMonth,
			array_slice(array_keys($monthUrls), 0, self::MONTHS_SHOWN),
			$this->getUrl($eStructure, $context, $filters, []),
			$query,
			fn(string $month) => 'period:'.$month.'-01'
		));

		$date = $this->readDate($query);

		if($date !== NULL) {
			$add('periodStart', $date, \util\DateUi::numeric($date, \util\DateUi::DATE));
			$add('periodEnd', $date, \util\DateUi::numeric($date, \util\DateUi::DATE));
		}

		$choices = $this->getChoices($eStructure);

		// Le texte cherché dans les annotations et « annotées · non annotées » forment une seule
		// famille, et poser l'un retire l'autre : « sans annotation » et « l'annotation contient… » ne
		// peuvent pas être vrais ensemble.
		if($query !== '') {
			$add('memo', $query, $query);
			$add('annotation', $query, $query, ['annotated' => NULL]);
		}

		$annotated = $choices['annotated'];
		unset($choices['annotated']);

		// « Opérations supprimées » partage la clé `status` mais pas la famille : le déroulant range
		// les familles dans l'ordre de leur première suggestion, et « État » vient après toutes les
		// autres, où le formulaire plaçait sa case à cocher.
		$deleted = $choices['status'][Cashflow::DELETED];
		unset($choices['status'][Cashflow::DELETED]);

		// Une opération désignée porte son propre état : la page écarte `status` quand elle est
		// supprimée, et sinon un état ne peut que garder cette ligne ou vider la liste.
		if(isset($filters['id'])) {
			unset($choices['status']);
			$deleted = NULL;
		}

		// Les états qui disent le travail à faire passent devant le sens du mouvement et les annotations.
		foreach(['status', 'proof', 'reconciliationStatus', 'type'] as $criterion) {
			foreach($choices[$criterion] ?? [] as $value => $label) {
				if($matches($label)) {
					$add($criterion, (string)$value, $label);
				}
			}
		}

		foreach($annotated as $value => $label) {
			if($matches($label)) {
				$add('annotated', $value, $label, ['annotation' => NULL]);
			}
		}

		if($deleted !== NULL and $matches($deleted)) {
			$add('status', Cashflow::DELETED, $deleted);
		}

		// Sans frappe, la période passe sous les autres familles, comme la date dans la recherche des ventes : les états qui
		// disent le travail à faire se lisent d'abord, et « Autre mois » s'ouvre sans repousser les familles. Devant du
		// texte, elle garde sa place, pour qu'un mois tapé reste ce que la touche Entrée retient.
		if($query === '') {
			$isPeriod = fn(array $suggestion) => in_array($suggestion['group'], [$this->getGroup('period', $isCashReceipts)], TRUE);
			$suggestions = [...array_values(array_filter($suggestions, fn(array $suggestion) => $isPeriod($suggestion) === FALSE)), ...array_values(array_filter($suggestions, $isPeriod))];
		}

		return $suggestions;

	}

	private function readNumber(string $query): ?float {

		$query = str_replace([' ', ',', '€'], ['', '.', ''], trim($query));

		if($query === '' or is_numeric($query) === FALSE or (float)$query <= 0) {
			return NULL;
		}

		return (float)$query;

	}

	private function readDate(string $query): ?string {

		$query = trim($query);

		if(preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $query, $parts) === 1) {
			[, $day, $month, $year] = $parts;
		} else if(preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})$#', $query, $parts) === 1) {
			[, $year, $month, $day] = $parts;
		} else {
			return NULL;
		}

		return checkdate((int)$month, (int)$day, (int)$year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : NULL;

	}

}
?>
