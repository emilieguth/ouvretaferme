<?php
namespace main;

/**
 * La version texte d'un e-mail garde les lignes et les liens de son HTML.
 *
 * Un seul convertisseur, `MailBlockUi::getTextBlock()`, sert les e-mails du logiciel et les campagnes
 * (`MailStructureUi::format()`) : un paragraphe, un élément de liste, un saut de ligne et un titre
 * gardent leur ligne, et un lien garde son adresse. Une liste d'un e-mail du logiciel ne prend ni
 * puce ni ligne vide en plus.
 *
 * Aucune écriture en base.
 *
 * Lancement : dev/test package=main file=MailTextBlock
 */
class MailTextBlockTest extends \Test {

	public function testSoftwareListKeepsItsText() {

		// La forme de la liste des justificatifs déposés (`accounting/proof/ui/Mail.u.php`)
		$html = '<p>Voici vos justificatifs :</p>';
		$html .= '<ul style="margin: 0; padding-left: 20px;">';
		$html .= '<li style="padding: 3px 0;"><a href="https://example.org/a">a.pdf</a></li>';
		$html .= '<li style="padding: 3px 0;"><a href="https://example.org/b">b.pdf</a></li>';
		$html .= '</ul>';
		$html .= '<p>Fin</p>';

		$this->assertEquals(
			"Voici vos justificatifs :\n\na.pdf : https://example.org/a\nb.pdf : https://example.org/b\n\nFin",
			new \ReflectionMethod(MailSoftwareUi::class, 'getTextBlock')->invoke(NULL, $html),
			'une liste d\'un e-mail du logiciel change de texte'
		);

	}

	public function testCampaignKeepsItsLinesAndLinks() {

		// Ce que l'éditeur rend d'une campagne : <br> sans barre oblique, un titre, une liste, un lien
		$html = new \editor\ReadorFormatterUi()->getFromXml(new \editor\XmlLib()->fromHtml(
			'<p>Intro</p>'.
			'<h3>Jeudi 17 décembre</h3>'.
			'<ul><li><b>Accueil</b><br/>Anne Roy, 1 place à pourvoir</li><li><b>Pesée</b><br/>2 places à pourvoir</li></ul>'.
			'<p>Une place vous convient. <a href="https://example.org/permanences">S\'inscrire</a></p>'
		), ['isEmail' => TRUE]);

		$text = MailStructureUi::format(new \structure\Structure(['id' => 1, 'name' => 'Structure']), 'Objet', $html, encapsulate: FALSE)[1];

		$this->assertEquals(
			"Intro\n\nJeudi 17 décembre\nAccueil\nAnne Roy, 1 place à pourvoir\nPesée\n2 places à pourvoir\n\nUne place vous convient. S'inscrire : https://example.org/permanences",
			$text,
			'la version texte d\'une campagne colle ses lignes ou perd l\'adresse de son lien'
		);

	}

}
?>
