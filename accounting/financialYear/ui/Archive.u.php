<?php
namespace financialYear;

Class ArchiveUi {

	public function __construct() {
		\Asset::css('financialYear', 'archive.css');
	}

	public function getManageTitle(\structure\Structure $eStructure): string {

		return \main\DesignUi::getPageHeader(
			$eStructure['eFinancialYear']->isCashReceipts() ? s("Archivage du livre des recettes") : s("Archivage des données de comptabilité"),
			create: $eStructure->canManageAccounting() ?
				\main\DesignUi::getCreateButton(\structure\StructureUi::urlConnected('/financialYear/archives:create'), s("Nouvelle archive")) :
				''
		);

	}

	public function create(\financialYear\Archive $eArchive): \Panel {

		$eStructure = \structure\Structure::getConnected();
		$form = new \util\FormUi();

		$h = $form->openAjax(\structure\StructureUi::urlConnected('/financialYear/archives:doCreate'), ['class' => 'archive-form-unknown']);

			$h .= $form->asteriskInfo();

			$h .= $form->hidden('financialYear', $eStructure['eFinancialYear']['id']);
			$h .= $form->dynamicGroups($eArchive, ['from*', 'to*'], [
				'from*' => function(\PropertyDescriber $d) use($eStructure) {

					$d->attributes['min'] = $eStructure['eFinancialYear']['startDate'];
					$d->attributes['max'] = $eStructure['eFinancialYear']['endDate'];
					$d->default = $eStructure['eFinancialYear']['startDate'];

				},
				'to*' => function(\PropertyDescriber $d) use($eStructure) {

					$d->default = $eStructure['eFinancialYear']['endDate'];
					$d->attributes['min'] = $eStructure['eFinancialYear']['startDate'];
					$d->attributes['max'] = $eStructure['eFinancialYear']['endDate'];

				},
			]);

			$documents = [];
			foreach(ArchiveSetting::DOCUMENT_TYPES as $document) {
				if($eStructure['eFinancialYear']->acceptArchive($document) === FALSE) {
					continue;
				}
				$documents[$document] = new ArchiveDocumentUi()->getTypeName($document);
			}

			$h .= $form->group(
				s("Documents à archiver"),
				$form->checkboxes('documents[]', $documents, ArchiveSetting::DOCUMENT_TYPES),
			);

			$h .= $form->group(
				content: $form->submit(
					s("Créer l'archive"),
					['data-waiter' => s("Création en cours")]
				)
			);

		$h .= $form->close();

		return new \Panel(
			id: 'panel-archive-create',
			title: $eStructure['eFinancialYear']->isCashReceipts() ? s("Créer une archive du livre des recettes") : s("Créer une archive des données de comptabilité"),
			body: $h
		);

	}

	public function getList(\Collection $cArchive, bool $isCashReceipts): string {

		$h = '<div class="util-block-info">';
		$h .= '<p>'.($isCashReceipts ?
			s("Les archives de votre livre des recettes peuvent être communiquées à l'administration fiscale en cas de contrôle ou être utilisées pour vos analyses personnelles.") :
			s("Les archives de vos données de comptabilité peuvent être communiquées à l'administration fiscale en cas de contrôle ou être utilisées pour vos analyses personnelles.")).'</p>';
		$h .= '</div>';

		if($cArchive->empty()) {
			$h .= \main\DesignUi::getBlockEmpty($isCashReceipts ? s("Aucune archive sur cette année") : s("Aucune archive sur cet exercice"));
			return $h;
		}

		$h .= '<div class="util-overflow-md">';

			$h .= '<table class="tr-even">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="td-min-content text-center">'.s("Archive").'</th>';
						$h .= '<th>'.($isCashReceipts ? s("Année") : s("Exercice")).'</th>';
						$h .= '<th>'.s("Début").'</th>';
						$h .= '<th>'.s("Fin").'</th>';
						$h .= '<th>'.s("Généré").'</th>';
						$h .= '<th>'.s("Génération").'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';


				foreach($cArchive as $eArchive) {

					$h .= '<tbody>';
						$h .= '<tr>';
							$h .= '<td class="text-center td-min-content">';
								$h .= '<span class="badge badge-reference">'.$eArchive['id'].'</span>';
							$h .= '</td>';
							$h .= '<td>';
								$h .= FinancialYearUi::getYear($eArchive['financialYear']);
							$h .= '</td>';
							$h .= '<td>';
								$h .= \util\DateUi::numeric($eArchive['from']);
							$h .= '</td>';
							$h .= '<td>';
								$h .= \util\DateUi::numeric($eArchive['to']);
							$h .= '</td>';
							$h .= '<td>';
								$h .= \util\DateUi::numeric($eArchive['createdAt'], \util\DateUi::DATE_HOUR_MINUTE);
							$h .= '</td>';
							$h .= '<td>';
								$h .= match($eArchive['reason']) {
									Archive::MANUAL => s("Manuelle"),
									Archive::CLOSING => s("À la clôture"),
								};
							$h .= '</td>';
						$h .= '</tr>';

						if($eArchive['cDocument']->notEmpty()) {
							$h .= '<tr>';
								$h .= '<td></td>';
								$h .= '<td colspan="5">';
									$h .= '<table class="archive-documents-table tr-hover">';
										foreach($eArchive['cDocument'] as $eArchiveDocument) {

											$h .= '<tr>';
												$h .= '<td class="td-min-content text-center">'.\Asset::icon('arrow-return-right').'</td>';
												$h .= '<td>'.new ArchiveDocumentUi()->getTypeName($eArchiveDocument['type']).'</td>';
												$h .= '<td>';
													$h .= '<span class="util-annotation">'.$eArchiveDocument['sha256'].'</span>';
												$h .= '</td>';
												$h .= '<td class="td-min-content">';
													$h .= '<a href="'.\structure\StructureUi::urlConnected('/financialYear/archives:get').'&id='.$eArchiveDocument['id'].'" data-ajax-download data-waiter class="btn btn-outline-primary">'.s("Télécharger").'</a>';
												$h .= '</td>';
											$h .= '</tr>';

										}
									$h .= '</table>';
								$h .= '</td>';
							$h .= '</tr>';
						}

					$h .= '</tbody>';
				}
			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	public static function p(string $property): \PropertyDescriber {

		$d = \cash\Archive::model()->describer($property, [
			'from' => s("Début des données à archiver"),
			'to' => s("Fin des données à archiver"),
		]);

		return $d;

	}

}
