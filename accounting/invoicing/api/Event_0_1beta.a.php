<?php
namespace invoicing;

/**
 * Pas de route propre (comme product\Stock) : un événement n'a pas d'existence hors de sa facture,
 * il sert uniquement à rendre invoicing\Event exportable en objet imbriqué complet (via
 * ApiData::exportCollection()) dans Invoicing.events, cf Invoicing_0_1betaApi.
 *
 * Ni partner ni attachmentHash : le premier désigne la connexion à la plateforme, dont la ligne porte
 * les jetons, le second un fichier du stockage interne.
 *
 * La charge utile de la plateforme (details) ne sort pas telle quelle : sa forme est celle du partenaire
 * et change avec lui. Sortent ce que l'écran de la facture en tire (EventUi::getStatusText()), par les
 * mêmes lectures : les montants, les notes et l'action demandée.
 */
class Event_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'invoicing';

	public function __construct() {

		$this->element(
			'invoicing\Event',
			fn() => [
				'id', 'statusCode', 'statusText', 'reason', 'amounts', 'notes', 'requestedAction', 'attachmentFilename', 'createdAt'
			],
			[
				'amounts' => fn(\ApiData $data, Event $e) => array_map(fn($amount) => [
					'typeCode' => $amount['type_code'],
					'amount' => $amount['net_amount'],
				], EventLib::extractEventAmounts($e['details'])),
				'notes' => fn(\ApiData $data, Event $e) => Event::getEventNotes($e['statusCode'], $e['details']),
				'requestedAction' => fn(\ApiData $data, Event $e) => Event::getRequestedActionCode($e['details']),
			]
		);

	}

	public function getNewModel(\ApiData $data): EventModel {
		throw new \UnsupportedException();
	}

	public function getNewElement(\ApiData $data): Event {
		throw new \UnsupportedException();
	}

}
?>
