<?php
/**
 * Rend un formulaire de TVA hors contexte web, pour l'inspecter (audit du cadre V, des colonnes,
 * des cases affichées). N'écrit rien.
 *
 * Usage :
 *   php framework/lime.php -e dev vat/vatRender cerfa=CA12A year=2025 > /tmp/ca12a.html
 */
new Page()
	->cli('index', function($data) {

		$type = mb_strtolower(GET('cerfa', 'string', 'CA12A'));
		$year = GET('year', 'int', 2025);

		$class = str_replace('Lib', 'Ui', \vat\CerfaLib::resolve($type, $year));

		$ui = new $class(0);

		$html = (function() use ($year) {

			$this->form = new \util\FormUi();
			$this->data = [];
			$this->attributes = [];
			$this->year = $year;
			$this->lastYear = $year - 1;
			$this->isDisabled = FALSE;
			// Une structure de métropole : l'adresse dit si les lignes des DOM sont pré-remplies
			$this->eStructure = new \structure\Structure(['id' => 1, 'legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]), 'legalPostcode' => '75001']);
			$this->eDeclaration = new \vat\Declaration(['from' => $year.'-01-01', 'to' => $year.'-12-31']);
			$this->vatParameters = ['from' => $year.'-01-01', 'to' => $year.'-12-31', 'limit' => ($year + 1).'-05-05'];

			return $this->getFrames();

		})->call($ui);

		echo '<!doctype html><meta charset="utf-8"><title>'.$type.' '.$year.'</title>';
		echo '<style>table{border-collapse:collapse;width:100%;font:12px sans-serif}td,th{border:1px solid #ccc;padding:2px 4px}input{width:90px}</style>';
		echo $html;

	});
?>
