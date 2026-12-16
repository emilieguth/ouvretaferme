<?php
namespace amap;

/**
 * La phrase d'écriture d'une campagne aux adhérents d'un contrat annonce des destinataires, pas des
 * adhérents : `CampaignLib::getSubscribers()` compte une adresse par titulaire et une par second
 * adhérent, si bien qu'un contrat de deux souscriptions partagées en annonce quatre.
 *
 * Lancement : dev/test package=amap file=CampaignContractSentence
 */
class CampaignContractSentenceTest extends \Test {

	public function testTheSentenceCountsRecipients(): void {

		$eCampaign = new \selling\Campaign([
			'source' => \selling\Campaign::AMAP_CONTRACT,
			'eContract' => new Contract(['id' => 1, 'name' => 'Légumes & fruits'])
		]);

		$sentence = CampaignUi::getSentence($eCampaign, 4);

		$this->assertTrue(str_contains($sentence, 'aux 4 destinataires du contrat <u>'.encode('Légumes & fruits').'</u>'), 'la phrase ne compte pas des destinataires : '.$sentence);
		$this->assertFalse(str_contains($sentence, 'adhérents'), 'la phrase compte encore des adhérents : '.$sentence);

		$sentence = CampaignUi::getSentence($eCampaign, 1);

		$this->assertTrue(str_contains($sentence, 'à l\'adhérent du contrat <u>'.encode('Légumes & fruits').'</u>'), 'témoin : la phrase d\'un seul destinataire ne nomme plus l\'adhérent : '.$sentence);

	}

}
?>
