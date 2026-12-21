<?php

namespace Aldaflux\AldafluxIdsSanteBundle\Command;

use Aldaflux\AldafluxIdsSanteBundle\Service\IdsUserSymfonyService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'ids:user:test', description: 'Vérifie qu\'un identifiant IDS correspond à un utilisateur de la base')]
class TestUserCommand extends Command
{
    public function __construct(private IdsUserSymfonyService $idsUserSymfony)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('username', InputArgument::OPTIONAL, 'Identifiant IDS, avec ou sans préfixe')
            ->setHelp(<<<'HELP'
La commande <info>%command.name%</info> cherche l'utilisateur comme le fait la connexion IDS
(préfixe retiré s'il est présent, puis méthode <comment>user.find_by</comment> de la configuration) :

  <info>php %command.full_name%</info> <comment>03jdupont</comment>

Sans argument, l'identifiant est demandé.
Code retour : 0 si l'utilisateur est trouvé, 1 sinon.
HELP);
    }

    protected function interact(InputInterface $input, OutputInterface $output): void
    {
        if (null === $input->getArgument('username')) {
            $input->setArgument('username', (new SymfonyStyle($input, $output))->ask('Identifiant'));
        }
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $username = (string) $input->getArgument('username');

        if ($this->idsUserSymfony->getUser($username)) {
            $output->writeln('Utilisateur '.$username.' trouvé !');

            return Command::SUCCESS;
        }

        $output->writeln('<error>Utilisateur '.$username.' non trouvé !</error>');

        return Command::FAILURE;
    }
}
