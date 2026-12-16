<?php
namespace external;

class File extends FileElement {

	/**
	 * Une photo du document, que la lecture passe à l'OCR. Un PDF et une feuille AmapJ en .xls ne le
	 * sont pas : seuls dans leur dépôt, ils se lisent chacun à sa façon.
	 */
	public function isPhoto(): bool {

		$this->expects(['type']);
		return in_array($this['type'], [self::JPEG, self::PNG], TRUE);

	}

	public function canRead(): bool {

		return \structure\Structure::getConnected()->canSelling();

	}

	public function canWrite(): bool {

		return \structure\Structure::getConnected()->canWriteSelling();

	}

	public function acceptContent(): bool {

		$this->expects(['document' => ['status', 'type']]);
		return $this['document']->acceptFiles();

	}

}
?>
