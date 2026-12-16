<?php
namespace asset;

/**
 * Pas de route propre, comme asset\Amortization : une révision n'a pas d'existence hors de
 * l'immobilisation qu'elle corrige, elle sert à rendre asset\Revision exportable en objet imbriqué
 * dans le champ revisions d'une immobilisation, cf Asset_0_1betaApi.
 *
 * depreciation n'est renseignée que sur une révision de type depreciation : c'est elle qui porte le
 * montant perdu, la révision ne retenant que la base du nouveau segment.
 */
class Revision_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'asset';

	public function __construct() {

		$this->element(
			'asset\Revision',
			fn() => [
				'id', 'financialYear', 'date', 'type',
				'amortizableBase', 'durationOld', 'durationNew',
				'depreciation', 'reason'
			]
		);

	}

	public function getNewModel(\ApiData $data): RevisionModel {
		throw new \UnsupportedException();
	}

	public function getNewElement(\ApiData $data): Revision {
		throw new \UnsupportedException();
	}

}
?>
