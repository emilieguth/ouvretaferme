<?php
namespace selling;

class MediaObserverLib {

	public static function getTypes(): array {

		return [

			// La classe reste dans base/media : selling\PdfContentLib est le nom du Lib du module selling\PdfContent
			'pdf-content' => [
				'class' => 'PdfContent',
				'element' => 'selling\PdfContent',
				'field' => 'hash'
			],

		];

	}

}
?>
