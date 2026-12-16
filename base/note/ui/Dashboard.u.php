<?php
namespace note;

class DashboardUi {

	public function getTitle(string $name): string {

		return match($name) {
			'note-latest' => s("Dernières notes")
		};

	}

	public function getUrlLabel(string $name): string {
		return s("Voir les notes");
	}

	public function render(string $name, \structure\Structure $eStructure, array $values): string {

		return match($name) {
			'note-latest' => $this->getLatest($eStructure, $values)
		};

	}

	/**
	 * Un rang par note, qui l'ouvre : son titre, derrière l'épingle si elle en porte une, comme sur la
	 * liste, et depuis quand elle a changé. `util-rows-truncate` tient un titre long sur sa ligne.
	 */
	private function getLatest(\structure\Structure $eStructure, array $notes): string {

		$rows = '';

		foreach($notes as $note) {

			$cells = '<div><span>'.\Asset::icon($note['pinned'] ? 'pin-angle-fill' : 'journal-text').' '.encode($note['title']).'</span></div>';
			$cells .= '<div class="util-annotation">'.\util\DateUi::ago($note['updatedAt']).'</div>';

			$rows .= \main\DesignUi::getRow('a', $cells, attributes: ['href' => NoteUi::url(new Note(['id' => $note['id'], 'structure' => $eStructure]))]);

		}

		return \main\DesignUi::getRows($rows, 'truncate');

	}

}
?>
