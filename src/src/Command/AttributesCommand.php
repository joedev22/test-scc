<?php


namespace App\Command;
use App\Entity\Product\Product;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Attribute\Model\Attribute;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Mailer\Sender\SenderInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

ini_set("default_socket_timeout", 1000);

class AttributesCommand extends Command
{
    protected static $defaultName = 'product:get-attributes';

    private $entityManager;
    private $mailSender;

    public function __construct(
        EntityManagerInterface $entityManager,
        SenderInterface $mailSender,
    )
    {
        $this->entityManager = $entityManager;
        $this->mailSender = $mailSender;

        parent::__construct();
    }

    protected function configure()
    {
        $this
            ->setDescription('Get products attributes.')
            ->setHelp('This command export products attributes.');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {

        $productRepository = $this->entityManager->getRepository(ProductInterface::class);
        $products = $productRepository->findAll();

        $csvPath = '/srv/sylius/csv/products_attributes.csv';
        $fp = fopen($csvPath, 'w');
        $headers = ['product_code', 'product_name', 'attribute_code', 'attribute_value'];
        fputcsv($fp, $headers, ";");
        foreach ($products as $product) {
            /** @var Product $product */
            $attributes = $product->getAttributes();

            foreach ($attributes as $attribute) {
                /** @var Attribute $attribute */
                fputcsv($fp, [$product->getCode(), $product->getName(), $attribute->getCode(), $attribute->getName()], ";");
            }
        }
        fclose($fp);

        return Command::SUCCESS;
    }
}
