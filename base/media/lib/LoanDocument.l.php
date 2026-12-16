<?php
namespace media;

/**
 * Le tableau d'amortissement ou le contrat d'un emprunt, déposé pour préremplir sa saisie.
 *
 * Le type n'écrit dans aucun champ d'élément (`field` à NULL) : la lecture qui le cite vit dans la
 * base de sa structure et ne reçoit le hash qu'après l'envoi. Le document se télécharge par une
 * route qui vérifie les droits, jamais par l'adresse du stockage, que le vhost ne sert pas.
 */
class LoanDocumentLib extends MediaLib {

	/**
	 * Le PDF est écrit tel qu'il a été déposé : la branche image de `MediaLib::send()` ne le concerne pas.
	 */
	public function send(\Element $eElement, &$hash, string $binary, int|string|null $fileType = NULL): bool {

		$this->addMedia($eElement, $hash, $fileType);

		MediaSetting::$mediaDriver->sendBinary($binary, $this->type.'/'.$hash.'.'.MediaUi::getExtension($hash));

		return TRUE;

	}

	/**
	 * Le fichier qu'a écrit `send()`, quand la transaction de son envoi est annulée : la ligne `media` part
	 * avec elle, le fichier reste sur le disque.
	 */
	public function deleteFile(string $hash): void {
		MediaSetting::$mediaDriver->delete($this->type.'/'.$hash.'.'.MediaUi::getExtension($hash));
	}

	/**
	 * Les hashes sont cités depuis les bases `structure_<id>`, que le nettoyage de nuit ne parcourt
	 * pas : sans cette surcharge, `MediaLib::clean()` remettrait le type entier en ACTIVE, `field` étant
	 * NULL, y compris les documents que `MediaLib::deleteByHash()` vient de passer en DELETED.
	 */
	public function clean(): bool {

		Media::model()
			->whereType($this->type)
			->whereStatus(Media::SEARCHING)
			->update([
				'status' => Media::ACTIVE
			]);

		return TRUE;

	}

}
?>
