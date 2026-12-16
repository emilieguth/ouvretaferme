<?php
namespace proof;

/**
 * La confirmation d'un nom lu (`\thirdParty\ThirdPartyLib::isNameConfirmed()`, lot nom-douteux, décidé le
 * 2026-11-06) : un nom que rien ne confirme ne s'écrit pas. Ce que la lecture en fait s'éprouve avec elle,
 * dans ses cas fermés.
 *
 * Les quatre noms lus sont ceux de pièces réelles, repris ici sans le reste de la pièce : aucune base
 * n'est lue.
 *
 * Lancement : dev/test package=proof file=ReadSecure
 */
class ReadSecureTest extends \Test {

	/**
	 * Un nom est confirmé quand chacun de ses mots se lit dans le nom du fichier ou un libellé : la
	 * moitié ne suffit plus, et un mot écorché sur deux suffit à le rendre douteux.
	 */
	public function testNameConfirmation(): void {

		$cases = [
			'un nom lu au logo, que ni le fichier ni la carte n\'écrivent' => [
				'S.A.S. ELEGUARD BIONOLEIN',
				['20260214-0000001-leclerc.jpeg', 'Paiement par carte x0000 e leclerc ville 14/02'],
				FALSE,
			],
			'un nom dont deux mots sur quatre sont écorchés' => [
				'FEU VERT CLÉONONT FÉBRIN D',
				['20260214-31368-feu vert.jpeg'],
				FALSE,
			],
			'un nom que le fichier ne nomme pas, l\'enseigne y étant une autre' => [
				'AGRO SERVICE IS DE TALLENDE',
				['20260311-60700410242-Bricomarché.jpeg'],
				FALSE,
			],
			'un nom illisible dont le fichier et le virement disent un autre' => [
				'Jenba jions le chevalard',
				['20260318-45-Pierre Gentiane.jpeg', 'Virement emis web gentiane pierre 45-pierre gent'],
				FALSE,
			],
			'le même nom, bien lu' => [
				'Pierre Gentiane',
				['20260318-45-Pierre Gentiane.jpeg'],
				TRUE,
			],
			'un nom que la carte écrit à une lettre près' => [
				'Atypic',
				['CB ATYPYC 12/03'],
				TRUE,
			],
			'un nom court, sans mot distinctif' => [
				'EDF',
				['PRLV SEPA EDF CLIENTS PARTICULIERS'],
				TRUE,
			],
			'un nom fait de mots communs, que le fichier écrit' => [
				'Jardins et Terres',
				['jardins-terres.pdf'],
				TRUE,
			],
			'un nom sans aucun mot' => [
				'S.A.',
				['sa.pdf'],
				FALSE,
			],
		];

		foreach($cases as $message => [$name, $labels, $expected]) {
			$this->assertEquals($expected, \thirdParty\ThirdPartyLib::isNameConfirmed($name, $labels), $message);
		}

	}

}
?>
