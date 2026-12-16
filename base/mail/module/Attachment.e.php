<?php
namespace mail;

class Attachment extends AttachmentElement {

	/**
	 * La pièce d'un e-mail système n'a pas de structure, et aucun écran ne la montre.
	 */
	public function canRead(): bool {

		$this->expects(['structure']);

		return (
			$this['structure']->notEmpty() and
			$this['structure']->canCommunication()
		);

	}

	/**
	 * Sans le contenu, qui pèse jusqu'à plusieurs mégaoctets : seul l'envoi le lit, par
	 * `AttachmentLib::getContentByIds()`.
	 */
	public static function getSelection(): array {

		return [
			'id', 'structure', 'name', 'type', 'upload', 'createdAt',
			'size' => new \Sql('OCTET_LENGTH(content)', 'int')
		];

	}

}
?>
