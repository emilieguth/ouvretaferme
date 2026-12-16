<?php
namespace selling;

/**
 * Pas de route propre (comme invoicing\Event) : un événement n'a pas d'existence hors de la vente ou
 * de la facture qui le porte. Il sert uniquement à rendre selling\History exportable en objet
 * imbriqué dans Sale.events, cf Sale_0_1betaApi.
 *
 * L'événement sort sous son fqn ('sale-created', 'sale-delivered'...) et non sous son libellé, qui
 * est traduit et donc instable.
 */
class History_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'sales';

	public function __construct() {

		$this->element(
			'selling\History',
			fn() => [
				'id', 'event', 'comment', 'date'
			],
			[
				'event' => fn(\ApiData $data, History $e) => $e['event']['fqn'],
			]
		);

	}

	public function getNewModel(\ApiData $data): HistoryModel {
		throw new \UnsupportedException();
	}

	public function getNewElement(\ApiData $data): History {
		throw new \UnsupportedException();
	}

}
?>
