<?php
namespace proof;

class Folder extends FolderElement {

	// Les droits sont ceux des justificatifs (DL-9) : qui les voit voit les dossiers, qui les range les tient.
	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	/**
	 * Un nom ne revient pas deux fois, ni sous un dossier libre ni sous un dossier fixe (DL-1). La
	 * collation de la colonne refuse déjà le doublon sans casse ni accent : l'étape le dit avant que
	 * l'index lève, et compare aussi aux dossiers fixes, qui ne sont pas des lignes de la table.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('name')
			->addAfterCheck('duplicate', function(?string $name): bool {

				$names = array_map(toFqn(...), ProofUi::getFolderNames());

				if(in_array(toFqn($name), $names, TRUE)) {
					return FALSE;
				}

				return (new FolderModel()
					->whereId('!=', fn() => $this['id'], if: $this->exists())
					->whereName($name)
					->exists() === FALSE);

			});

	}

}
?>
