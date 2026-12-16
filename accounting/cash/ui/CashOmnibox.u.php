<?php
namespace cash;

/**
 * La recherche d'un cahier de caisse, en omnibox repliée tirée de l'adresse (`main\OmniboxUi::getFromSearch()`).
 *
 * Les choix tiennent en une douzaine de libellés fixes, ils voyagent donc avec la page et le déroulant les
 * filtre à la frappe, sans source de suggestions à interroger.
 */
class CashOmniboxUi {

	/**
	 * @param bool $isMember Les apports se nomment ceux d'un membre : le cahier se lit d'abord au mois du jour, dont
	 * l'exercice suit le plan des associations (`CashUi::isMemberDate()`).
	 */
	public function __construct(
		private bool $isMember = FALSE
	) {
	}

	/**
	 * @param int $found Ce que trouve la recherche, toutes pages confondues.
	 */
	public function get(Register $eRegister, \Search $search, int $found): string {

		// Le cahier voyage avec la recherche (`register=`), pas la page de la pagination : une autre recherche
		// repart de la première page.
		return \main\OmniboxUi::getFromSearch(
			$search,
			$this->getSearchFields($eRegister),
			\structure\StructureUi::urlCash($eRegister),
			placeholder: $eRegister['isCashReceipts'] ? s("Sortie, vente, dépôt à la banque...") : s("Débit, vente, dépôt à la banque..."),
			count: $search->empty() ? NULL : p("{value} opération", "{value} opérations", $found)
		);

	}

	/**
	 * Un critère n'a qu'une valeur à la fois : en choisir une autre de la même famille remplace la première.
	 */
	public function getSearchFields(Register $eRegister): array {

		$fields = [];

		foreach($this->getChoices($eRegister) as $criterion => $values) {
			$field = [
				'name' => $criterion,
				'group' => $this->getGroup($criterion),
				'values' => $values,
				'chips' => TRUE,
			];

			// Le numéro de compte décide du travail qui reste : posé en vert, manquant en orange, comme dans la liste.
			if($criterion === 'accountNumber') {
				$field['tints'] = ['with' => 'badge-success', 'without' => 'badge-warning'];
			}

			$fields[] = $field;
		}

		return $fields;

	}

	protected function getGroup(string $criterion): string {

		return match($criterion) {
			'type' => s("Mouvement"),
			'source' => s("Opération"),
			'accountNumber' => s("Numéro de compte"),
		};

	}

	/**
	 * Les numéros de compte ne se proposent que sur un cahier qui les tient aujourd'hui (usesAccounts), donc
	 * jamais au livre des recettes.
	 */
	protected function getChoices(Register $eRegister): array {

		$choices = [
			'type' => [
				Cash::DEBIT => CashUi::getTypeLabel(Cash::DEBIT, $eRegister['isCashReceipts']),
				Cash::CREDIT => CashUi::getTypeLabel(Cash::CREDIT, $eRegister['isCashReceipts']),
			],
			'source' => [],
		];

		foreach(array_keys(CashSetting::SEARCH_SOURCES) as $source) {
			$choices['source'][$source] = $this->getSourceLabel($source);
		}

		if($eRegister['usesAccounts']) {
			$choices['accountNumber'] = [
				'without' => s("Sans numéro de compte"),
				'with' => s("Avec numéro de compte"),
			];
		}

		return $choices;

	}

	/**
	 * Une famille ajoutée à `CashSetting::SEARCH_SOURCES` sans libellé lève ici plutôt que de
	 * manquer à la recherche.
	 */
	protected function getSourceLabel(string $source): string {

		return match($source) {
			'sell' => s("Ventes à un client"),
			'buy' => s("Achats à un fournisseur"),
			'bank' => s("Retraits et dépôts à la banque"),
			'private' => $this->isMember ? s("Apports et sorties des membres") : s("Apports et prélèvements de l'exploitant"),
			'wallet' => s("Cagnotte"),
			'balance' => s("Écarts de caisse"),
			'initialCorrection' => s("Corrections du solde initial"),
			'other' => s("Autres opérations"),
		};

	}

}
?>
