<?php
namespace invoicing;

class Event extends EventElement {

	private const NOTE_PLACEHOLDERS = ['DESCRIPTION', 'TEXT'];

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	public static function getSelection(): array {
		return parent::getSelection() + ['user' => ['id', 'firstName', 'lastName'],];
	}

	public function acceptDownloadAttachment(): bool {

		return $this['attachmentHash'] !== NULL and $this->canRead();

	}

	/**
	 * Les blocs que la plateforme a transmis, sans les motifs AFNOR que la synchronisation range à côté
	 * d'eux sous la clé `afnorReasons` (SuperpdpSynchronizer::fillEventReason()) : un bloc se reconnaît
	 * à sa clé entière. La plateforme pose ces blocs et rien ne garantit leur forme : un bloc qui n'est
	 * pas un tableau ne porte ni montant ni note, et s'écarte ici plutôt que de faire tomber chaque
	 * lecteur des blocs, l'écran comme l'API.
	 */
	public static function getBlocks(?array $details): array {

		return array_filter($details ?? [], fn($detail, $key) => (is_int($key) and is_array($detail)), ARRAY_FILTER_USE_BOTH);

	}

	/**
	 * Les notes d'un bloc. Celles des statuts de PARTY_NOTE_STATUSES sont écrites par une partie à la
	 * facture et se rendent entières. Les autres viennent du PPF, qui pose autant de messages que
	 * d'erreurs, un par ligne, et poursuit un énoncé sur des lignes indentées : seul un retour en début
	 * de ligne sépare deux messages. Le PPF pose aussi parfois l'intitulé de son modèle à la place du
	 * commentaire (rejet ADR_ERR du 25/09/2026), qui ne dit rien et ne se rend pas.
	 */
	public static function getNotes(string $status, array $detail): array {

		$notes = [];

		foreach($detail['notes'] ?? [] as $note) {

			foreach($note['contents'] ?? [] as $content) {

				if(empty($content['content'])) {
					continue;
				}

				if(in_array($status, InvoicingSetting::PARTY_NOTE_STATUSES)) {
					$notes[] = $content['content'];
				} else {
					array_push($notes, ...array_filter(
						array_map(trim(...), preg_split('/\R(?=\S)/', $content['content'])),
						fn($line) => ($line !== '' and in_array($line, self::NOTE_PLACEHOLDERS, TRUE) === FALSE)
					));
				}

			}

		}

		return $notes;

	}

	/** Les notes de tous les blocs d'un événement, à la suite. */
	public static function getEventNotes(string $status, ?array $details): array {

		$notes = [];

		foreach(self::getBlocks($details) as $detail) {
			array_push($notes, ...self::getNotes($status, $detail));
		}

		return $notes;

	}

	/**
	 * L'action que le motif AFNOR demande à l'émetteur. NOA dit qu'aucune n'est demandée, et vaut donc
	 * l'absence d'action.
	 */
	public static function getRequestedActionCode(?array $details): ?string {

		$requestedActionCode = $details['afnorReasons'][0]['requestedActionCode'] ?? NULL;

		if($requestedActionCode === EventSetting::REQUESTED_ACTION_NONE) {
			return NULL;
		}

		return $requestedActionCode;

	}

}
?>
