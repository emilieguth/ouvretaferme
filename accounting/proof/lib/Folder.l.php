<?php
namespace proof;

/**
 * Les dossiers que la structure crée pour classer ses justificatifs à sa façon (DL-1). Un dossier libre
 * est un classement : il ne change ni l'état de traitement (DL-4) ni la conservation (DL-5).
 */
class FolderLib extends FolderCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['name'];
	}

	/**
	 * Le dossier libre que montre une liste, d'après son onglet et le dossier qu'elle envoie : aucun hors de
	 * l'onglet des dossiers libres.
	 */
	public static function getListed(string $tab, int $id): Folder {

		return ($tab === 'customFolder') ? self::getById($id) : new Folder();

	}

	public static function getAll(): \Collection {

		return Folder::model()
			->select(Folder::getSelection())
			->sort(['name' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Ses justificatifs reviennent hors dossier, corbeille comprise, et aucun n'est supprimé (DL-6).
	 */
	public static function delete(Folder $e): void {

		Folder::model()->beginTransaction();

			ProofLib::emptyFolder($e);

			parent::delete($e);

		Folder::model()->commit();

	}

}
?>
