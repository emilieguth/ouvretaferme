<?php
namespace bank;

/**
 * Pas de route propre, comme asset\Amortization : un rapprochement n'existe pas hors du mouvement
 * bancaire qu'il justifie, il sert à rendre bank\Reconciliation exportable en objet imbriqué dans
 * le champ reconciliations d'un mouvement lu par son identifiant.
 *
 * Un mouvement peut en porter plusieurs : un virement qui solde trois factures donne trois lignes,
 * dont les montants se totalisent au sien. source dit vers quel module pointe la ligne, et seule la
 * référence correspondante est renseignée.
 */
class Reconciliation_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'bank';

	public function __construct() {

		$this->element(
			'bank\Reconciliation',
			fn() => [
				'id', 'source', 'amount', 'paidAt',
				'invoice', 'invoicing', 'sale', 'cash', 'wallet',
				'payment', 'paymentMethod', 'cashStatus'
			]
		);

	}

	public function getNewModel(\ApiData $data): ReconciliationModel {
		throw new \UnsupportedException();
	}

	public function getNewElement(\ApiData $data): Reconciliation {
		throw new \UnsupportedException();
	}

}
?>
