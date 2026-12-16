<?php
namespace cash;

class ArchiveUi {

	public function __construct() {

		\Asset::css('cash', 'cash.css');
		\Asset::js('cash', 'cash.js');

	}

	public function getList(\Collection $cArchive): string {

		$eStructure = \structure\Structure::getConnected();

		if(new Archive()->acceptRead() === FALSE) {
			$h = \selling\ArchiveUi::getClosed(\structure\StructureUi::urlConnected('/cash/archives', $eStructure));
		} else {

			$h = '<div class="util-block-info">';
			$h .= '<p>';
				$h .= s("Les archives de vos données des cahiers de caisse peuvent être communiquées à l'administration fiscale en cas de contrôle ou être utilisées pour vos analyses personnelles.");
				if($eStructure->conf(\structure\Feature::class)['hasSales']) {
					$h .= ' '.s("Ces archives viennent en complément des <link>archives que vous pouvez réaliser à partir de vos ventes</link>.", ['link' => '<a href="'.\structure\StructureUi::urlSellingSalesArchives($eStructure).'">']);
				}
			$h .= '</p>';
			$h .= '</div>';

		}

		if($cArchive->empty()) {
			$h .= '<div class="util-empty">'.s("Vous n'avez pas encore généré d'archive de vos cahiers de caisse.").'</div>';
			return $h;
		}

		$h .= '<div class="util-overflow-md">';

			$h .= '<table class="tr-even">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="td-min-content text-center">'.s("Archive").'</th>';
						$h .= '<th>'.s("Début").'</th>';
						$h .= '<th>'.s("Fin").'</th>';
						$h .= '<th>'.s("SHA256").'</th>';
						$h .= '<th>'.s("Généré").'</th>';
						if(new Archive()->acceptRead()) {
							$h .= '<th></th>';
						}
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

				foreach($cArchive as $eArchive) {

					$h .= '<tr>';
						$h .= '<td class="text-center">';
							$h .= '<span class="badge badge-reference">'.$eArchive['id'].'</span>';
						$h .= '</td>';
						$h .= '<td>';
							$h .= \util\DateUi::numeric($eArchive['from']);
						$h .= '</td>';
						$h .= '<td>';
							$h .= \util\DateUi::numeric($eArchive['to']);
						$h .= '</td>';
						$h .= '<td>';
							$h .= '<span class="util-annotation">'.$eArchive['sha256'].'</span>';
						$h .= '</td>';
						$h .= '<td>';
							$h .= \util\DateUi::numeric($eArchive['createdAt'], \util\DateUi::DATE_HOUR_MINUTE);
						$h .= '</td>';
						if($eArchive->acceptRead()) {
							$h .= '<td>';
								$h .= '<a href="'.\structure\StructureUi::urlConnected('/cash/archives:get').'&id='.$eArchive['id'].'" data-ajax-download data-waiter class="btn btn-outline-primary">'.\Asset::icon('file-earmark-zip').' '.s("Télécharger").'</a>';
							$h .= '</td>';
						}
					$h .= '</tr>';
				}
				$h .= '</tbody>';
			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	public function getArchiveName(Archive $eArchive): string {
		return s("archive-caisse-{value}.zip", $eArchive['id']);
	}

	/**
	 * Le mode d'emploi joint au fichier, pour l'administration fiscale qui le reçoit sans connaître Ouvretaferme.
	 */
	public function getNotice(Archive $eArchive, string $integrity): string {

		$file = 'archive-'.$eArchive['id'].'.csv';

		$text = s("Archive {id} des cahiers de caisse, du {from} au {to}, générée le {createdAt}", [
			'id' => $eArchive['id'],
			'from' => \util\DateUi::numeric($eArchive['from']),
			'to' => \util\DateUi::numeric($eArchive['to']),
			'createdAt' => \util\DateUi::numeric($eArchive['createdAt'], \util\DateUi::DATE_HOUR_MINUTE),
		])."\n\n";

		$text .= s("CONTENU")."\n\n";
		$text .= s("Le fichier {value} contient les opérations validées des cahiers de caisse datées de la période, une par ligne, dans l'ordre des cahiers puis des opérations.", $file)."\n\n";
		$text .= s("Il est au format CSV, encodé en UTF-8, avec le point-virgule comme séparateur de champs et la virgule comme séparateur décimal. Les dates sont écrites jour/mois/année.")."\n\n";
		$text .= s("Sa première ligne nomme les colonnes, dans cet ordre.")."\n";

		foreach(new CsvUi()->getExportHeader() as $column) {
			$text .= '- '.$column."\n";
		}

		$text .= "\n".new \securing\SignatureUi()->getNoticeIntegrity($file, $eArchive['sha256'], $integrity);

		return $text;

	}

	public function create(\cash\Archive $eArchive): \Panel {


		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/cash/archives:doCreate'), ['class' => 'archive-form-unknown']);

			$h .= $form->asteriskInfo();

			$h .= $form->dynamicGroups($eArchive, ['from*', 'to*']);

			$h .= $form->group(
				content: $form->submit(
					s("Créer l'archive"),
					['data-waiter' => s("Création en cours")]
				)
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-archive-create',
			title: s("Créer une archive des cahiers de caisse"),
			body: $h
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = \cash\Archive::model()->describer($property, [
			'from' => s("Début des données à archiver"),
			'to' => s("Fin des données à archiver"),
		]);

		return $d;

	}

}
?>
