<?php
namespace reference;

class WebsiteDomainLib extends WebsiteDomainCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['internalDomain'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['internalDomain', 'domain'];
	}

	public static function getByStructure(\structure\Structure $eStructure): WebsiteDomain {

		return WebsiteDomain::model()
			->select(WebsiteDomain::getSelection())
			->whereStructure($eStructure)
			->get();

	}

	/**
	 * Les structures qui ont un site, pour un ménage : l'annuaire les nomme sans ouvrir les bases du parc, et une base
	 * dont les tables manquent lève au lieu d'être passée, ce qu'un ménage de médias prendrait pour des images orphelines.
	 * La liste se lit sur tout le parc, par une tâche qui ouvre ensuite chaque structure.
	 */
	public static function getStructureIds(): array {

		return WebsiteDomain::model()
			->getColumn('structure')
			->getIds();

	}

	public static function getByInternalDomain(string $internalDomain): WebsiteDomain {

		return WebsiteDomain::model()
			->select(WebsiteDomain::getSelection())
			->whereInternalDomain($internalDomain)
			->get();

	}

	public static function getByDomain(string $domain): WebsiteDomain {

		return WebsiteDomain::model()
			->select(WebsiteDomain::getSelection())
			->whereDomain($domain)
			->get();

	}

	/**
	 * Un nom des domaines que l'installation sert elle-même ou que l'exploitant garde, nus ou en sous-domaine : le site
	 * d'une structure qui le prendrait répondrait à la place de Ouvretaferme. Un nom servi demain sous ces domaines est
	 * déjà gardé.
	 */
	public static function isDomainReserved(string $domain): bool {

		$domainsReserved = [\Lime::getDomain(), ...\website\WebsiteSetting::DOMAINS_RESERVED];

		foreach(\Lime::getSessionHosts() as $host) {
			$domainsReserved[] = analyze_url('https://'.$host)['domain'];
		}

		return array_any($domainsReserved, fn(string $domainReserved) => ($domain === $domainReserved or str_ends_with($domain, '.'.$domainReserved)));

	}

}
?>
