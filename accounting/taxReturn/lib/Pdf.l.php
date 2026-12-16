<?php
namespace taxReturn;

/**
 * Le PDF de la liasse (R126 à R130) : les feuillets de l'écran, rendus par Puppeteer depuis la page distante
 * `taxReturn/pdf`, avec l'état de la liasse en tête de chaque page.
 */
class PdfLib {

	const DRAFT = 'draft';
	const DEPOSITED = 'deposited';
	const REPLACED = 'replaced';
	const WITHDRAWN = 'withdrawn';

	/**
	 * @param string $title Le titre du document PDF
	 * @param string $header L'en-tête répété sur chaque page (gabarit Puppeteer)
	 */
	public static function build(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $form, Deposit $eDeposit, string $title, string $header): string {

		// La page rendue s'authentifie par sa seule clé distante : ses paramètres passent par http_build_query()
		// pour qu'une valeur ne puisse pas y ajouter un second structure=, que PHP retiendrait
		$url = \Lime::getUrl().\structure\StructureUi::urlConnected('/taxReturn/pdf', $eStructure).'&'.http_build_query([
			'financialYear' => $eFinancialYear['id'],
			'form' => $form,
			'deposit' => $eDeposit->empty() ? 0 : $eDeposit['id'],
		]);

		$content = \overview\PdfLib::build($url, $title, \financialYear\PdfUi::getFooter(), NULL, $header);

		// CL-162 : Puppeteer n'écrit le fichier qu'à la fin du rendu, un rendu interrompu ne laisse rien, et
		// rien ne doit alors partir à la place d'un PDF
		if($content === '') {
			throw new \FailAction('taxReturn\Deposit::pdf');
		}

		return $content;

	}

	/**
	 * Ce qu'est la liasse rendue, que le PDF écrit en travers de chaque page quand elle ne vaut pas dépôt :
	 * un dépôt retiré garde sa photo lisible (R124), sans plus être la liasse déposée.
	 *
	 * @param Deposit $eDeposit Un dépôt de DepositLib::getByFinancialYear(), qui connaît celui qui le remplace
	 */
	public static function getState(Deposit $eDeposit): string {

		if($eDeposit->isWithdrawn() === FALSE) {
			return self::DEPOSITED;
		} else if($eDeposit['eDepositNext']->notEmpty()) {
			return self::REPLACED;
		} else {
			return self::WITHDRAWN;
		}

	}

	/**
	 * Le brouillon tel qu'il est au moment du geste, sous la forme d'un dépôt qui n'est pas enregistré : le PDF
	 * d'un brouillon et celui d'une liasse déposée se rendent ainsi depuis une photo, par le même chemin (R128).
	 */
	public static function getDraft(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $form): Deposit {

		return new Deposit([
			'financialYear' => $eFinancialYear,
			'form' => $form,
			'depositedOn' => NULL,
			'withdrawnAt' => NULL,
			'photo' => DepositLib::encodePhoto(DepositLib::getPhoto($eStructure, $eFinancialYear, $form), $form),
		]);

	}

}
?>
