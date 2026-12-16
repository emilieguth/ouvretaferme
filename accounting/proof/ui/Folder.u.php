<?php
namespace proof;

/**
 * Les dossiers libres (DL-1) : le panneau qui en crée un, celui qui le renomme, et la roue de sa carte et
 * du titre du dossier ouvert.
 */
class FolderUi {

	public function __construct() {

		\Asset::css('proof', 'proof.css');

	}

	public static function urlCreate(): string {
		return \structure\StructureUi::urlConnected('/proof/folder:create');
	}

	/**
	 * La roue d'un dossier libre, même menu sur sa carte et sur le titre du dossier ouvert. La
	 * suppression dit combien il contient de justificatifs, qui restent hors de tout dossier (DL-6).
	 */
	public function getActions(Folder $eFolder): string {

		$confirm = ($eFolder['proofs'] === 0) ?
			s("Supprimer le dossier {value} ?", $eFolder['name']) :
			p("Le dossier {name} contient {value} justificatif. Ce justificatif ne sera plus rangé dans aucun dossier. On supprime ?", "Le dossier {name} contient {value} justificatifs. Ces justificatifs ne seront plus rangés dans aucun dossier. On supprime ?", $eFolder['proofs'], ['name' => $eFolder['name']]);

		$items = '';

		if($eFolder->assertUpdate()) {
			$items .= '<a href="'.\structure\StructureUi::urlConnected('/proof/folder:update').'&id='.$eFolder['id'].'" class="dropdown-item">'.s("Renommer").'</a>';
		}
		if($eFolder->assertUpdate() and $eFolder->assertDelete()) {
			$items .= '<div class="dropdown-divider"></div>';
		}
		if($eFolder->assertDelete()) {
			$items .= '<a data-ajax="'.\structure\StructureUi::urlConnected('/proof/folder:doDelete').'" post-id="'.$eFolder['id'].'" data-confirm="'.encode($confirm).'" class="dropdown-item">'.s("Supprimer").'</a>';
		}

		return \main\DesignUi::getGear($items, encode($eFolder['name']), 'btn-sm');

	}

	/** `$ids`, les justificatifs que le nouveau dossier recevra, quand on le crée en rangeant. */
	public function create(Folder $eFolder, array $ids): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/proof/folder:doCreate'), ['autocomplete' => 'off']);

			foreach($ids as $id) {
				$h .= $form->hidden('ids[]', $id);
			}

			$h .= $form->dynamicGroup($eFolder, 'name*');
			$h .= $form->group(content: $form->submit(s("Créer le dossier")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-proof-folder-create',
			title: s("Nouveau dossier"),
			body: $h
		);

	}

	public function update(Folder $eFolder): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/proof/folder:doUpdate'), ['autocomplete' => 'off']);

			$h .= $form->hidden('id', $eFolder);
			$h .= $form->dynamicGroup($eFolder, 'name*');
			$h .= $form->group(content: $form->submit(s("Enregistrer")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-proof-folder-update',
			title: s("Renommer le dossier"),
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		return Folder::model()->describer($property, [
			'name' => s("Nom"),
		]);

	}

}
?>
