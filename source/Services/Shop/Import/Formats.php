<?php

declare(strict_types=1);

namespace Source\Services\Shop\Import;

/**
 * O que cada plataforma escreve no cabeçalho da planilha e o que isso quer dizer aqui.
 *
 * Os nomes estão como str_slug() os deixa. Fonte de cada formato e o que não foi confirmado: docs/IMPORTAR-LOJA.md.
 */
final class Formats
{
    public const PLATFORMS = ['tray' => 'Tray', 'nuvemshop' => 'Nuvemshop', 'shopify' => 'Shopify', 'woocommerce' => 'WooCommerce', 'lojaintegrada' => 'Loja Integrada', 'moveshop' => 'Modelo da Moveshop', 'outra' => 'Outra planilha'];

    /** Campos que a pessoa pode escolher para uma coluna de produtos. */
    public const PRODUCT = [
        'name' => 'Nome do produto', 'subtitle' => 'Descrição curta', 'description' => 'Descrição', 'brand' => 'Marca', 'ncm' => 'NCM', 'categories' => 'Categorias',
        'category1' => 'Categoria, nível 1', 'category2' => 'Categoria, nível 2', 'category3' => 'Categoria, nível 3', 'category4' => 'Categoria, nível 4', 'category5' => 'Categoria, nível 5',
        'published' => 'Visível na loja', 'featured' => 'Destaque', 'sku' => 'SKU', 'gtin' => 'Código de barras',
        'price' => 'Preço', 'sale_price' => 'Preço promocional', 'compare_at' => 'Preço antigo, riscado', 'sale_from' => 'Início da promoção', 'sale_to' => 'Fim da promoção', 'cost' => 'Custo',
        'stock' => 'Estoque', 'stock_managed' => 'Controla estoque', 'in_stock' => 'Tem estoque', 'weight' => 'Peso', 'length' => 'Comprimento', 'width' => 'Largura', 'height' => 'Altura', 'dimension_unit' => 'Unidade das medidas',
        'images' => 'Fotos', 'variant_image' => 'Foto da variação', 'old_url' => 'Endereço antigo',
        'group' => 'Identificador do produto', 'type' => 'Tipo da linha', 'parent' => 'Produto pai', 'option' => 'Variação com o nome da coluna',
        'option1_name' => 'Variação 1, nome', 'option1_value' => 'Variação 1, valor', 'option2_name' => 'Variação 2, nome', 'option2_value' => 'Variação 2, valor', 'option3_name' => 'Variação 3, nome', 'option3_value' => 'Variação 3, valor',
    ];
    public const CONTACTS = ['email' => 'E-mail', 'full_name' => 'Nome completo', 'first_name' => 'Nome', 'last_name' => 'Sobrenome', 'accepts' => 'Aceita receber ofertas'];
    /** Estes podem vir em mais de uma coluna. */
    public const MANY = ['images', 'option', 'published'];

    private const COLUMNS = [
        'nuvemshop' => [
            'identificador-url' => 'group', 'nome' => 'name', 'categorias' => 'categories', 'nome-da-variacao-1' => 'option1_name', 'valor-da-variacao-1' => 'option1_value', 'nome-da-variacao-2' => 'option2_name', 'valor-da-variacao-2' => 'option2_value', 'nome-da-variacao-3' => 'option3_name', 'valor-da-variacao-3' => 'option3_value',
            'preco' => 'price', 'preco-promocional' => 'sale_price', 'peso' => 'weight', 'altura' => 'height', 'largura' => 'width', 'comprimento' => 'length', 'profundidade' => 'length', 'estoque' => 'stock', 'sku' => 'sku', 'codigo-de-barras' => 'gtin',
            'exibir-na-loja' => 'published', 'descricao' => 'description', 'marca' => 'brand', 'custo' => 'cost',
        ],
        'shopify' => [
            'handle' => 'group', 'url-handle' => 'group', 'title' => 'name', 'body-html' => 'description', 'description' => 'description', 'vendor' => 'brand', 'type' => 'categories', 'published' => 'published', 'published-on-online-store' => 'published', 'status' => 'published',
            'option1-name' => 'option1_name', 'option1-value' => 'option1_value', 'option2-name' => 'option2_name', 'option2-value' => 'option2_value', 'option3-name' => 'option3_name', 'option3-value' => 'option3_value',
            'variant-sku' => 'sku', 'sku' => 'sku', 'variant-barcode' => 'gtin', 'barcode' => 'gtin', 'barcodes' => 'gtin', 'variant-price' => 'price', 'price' => 'price', 'variant-compare-at-price' => 'compare_at', 'compare-at-price' => 'compare_at', 'cost-per-item' => 'cost',
            'variant-inventory-tracker' => 'stock_managed', 'inventory-tracker' => 'stock_managed', 'variant-inventory-qty' => 'stock', 'inventory-quantity' => 'stock', 'variant-grams' => 'weight', 'weight-value' => 'weight',
            'packed-product-length' => 'length', 'packed-product-width' => 'width', 'packed-product-height' => 'height', 'packed-product-dimension-unit' => 'dimension_unit', 'image-src' => 'images', 'product-image-url' => 'images', 'variant-image' => 'variant_image', 'variant-image-url' => 'variant_image',
        ],
        'woocommerce' => [
            'id' => 'group', 'type' => 'type', 'sku' => 'sku', 'gtin-upc-ean-or-isbn' => 'gtin', 'name' => 'name', 'published' => 'published', 'is-featured' => 'featured', 'short-description' => 'subtitle', 'description' => 'description', 'date-sale-price-starts' => 'sale_from', 'date-sale-price-ends' => 'sale_to',
            'in-stock' => 'in_stock', 'stock' => 'stock', 'weight' => 'weight', 'length' => 'length', 'width' => 'width', 'height' => 'height', 'sale-price' => 'sale_price', 'regular-price' => 'price', 'categories' => 'categories', 'images' => 'images', 'parent' => 'parent', 'brands' => 'brand', 'brand' => 'brand', 'cost-of-goods' => 'cost',
            'attribute-1-name' => 'option1_name', 'attribute-1-value-s' => 'option1_value', 'attribute-2-name' => 'option2_name', 'attribute-2-value-s' => 'option2_value', 'attribute-3-name' => 'option3_name', 'attribute-3-value-s' => 'option3_value',
            // A exportação sai no idioma da loja. Os nomes em português não constam na documentação: o que mudar se acerta na tela.
            'tipo' => 'type', 'gtin-upc-ean-ou-isbn' => 'gtin', 'nome' => 'name', 'publicado' => 'published', 'em-destaque' => 'featured', 'descricao-curta' => 'subtitle', 'descricao' => 'description', 'em-estoque' => 'in_stock', 'estoque' => 'stock', 'peso' => 'weight', 'comprimento' => 'length', 'largura' => 'width', 'altura' => 'height',
            'preco-promocional' => 'sale_price', 'preco' => 'price', 'preco-normal' => 'price', 'categorias' => 'categories', 'imagens' => 'images', 'ascendente' => 'parent', 'marcas' => 'brand',
            'nome-do-atributo-1' => 'option1_name', 'valores-do-atributo-1' => 'option1_value', 'valor-es-do-atributo-1' => 'option1_value', 'nome-do-atributo-2' => 'option2_name', 'valores-do-atributo-2' => 'option2_value', 'valor-es-do-atributo-2' => 'option2_value', 'nome-do-atributo-3' => 'option3_name', 'valores-do-atributo-3' => 'option3_value', 'valor-es-do-atributo-3' => 'option3_value',
        ],
        'lojaintegrada' => [
            'tipo' => 'type', 'sku-pai' => 'parent', 'sku' => 'sku', 'ativo' => 'published', 'destaque' => 'featured', 'ncm' => 'ncm', 'gtin' => 'gtin', 'nome' => 'name', 'descricao-completa' => 'description', 'estoque-gerenciado' => 'stock_managed', 'estoque-quantidade' => 'stock',
            'preco-custo' => 'cost', 'preco-cheio' => 'price', 'preco-promocional' => 'sale_price', 'marca' => 'brand', 'peso-em-kg' => 'weight', 'altura-em-cm' => 'height', 'largura-em-cm' => 'width', 'comprimento-em-cm' => 'length',
            'categoria-nome-nivel-1' => 'category1', 'categoria-nome-nivel-2' => 'category2', 'categoria-nome-nivel-3' => 'category3', 'categoria-nome-nivel-4' => 'category4', 'categoria-nome-nivel-5' => 'category5', 'url-antiga' => 'old_url',
        ],
        'tray' => [
            'codigo-produto' => 'group', 'codigo-do-produto' => 'group', 'codigo-do-produto-id-tray' => 'group', 'nome-produto' => 'name', 'nome-do-produto' => 'name', 'descricao-grande' => 'description', 'imagem-principal' => 'images', 'imagens-adicionais' => 'images',
            'preco-venda' => 'price', 'preco-de-venda' => 'price', 'preco-promocao' => 'sale_price', 'inicio-promocao' => 'sale_from', 'fim-promocao' => 'sale_to', 'preco-de-custo' => 'cost', 'peso' => 'weight', 'estoque-atual' => 'stock', 'estoque-do-produto' => 'stock', 'disponivel' => 'published', 'exibir-na-loja' => 'published',
            'selo-destaque' => 'featured', 'marca' => 'brand', 'referencia' => 'sku', 'referencia-codigo-do-fornecedor' => 'sku', 'ean' => 'gtin', 'ncm' => 'ncm', 'tamanho' => 'option', 'cor' => 'option', 'comprimento' => 'length', 'largura' => 'width', 'altura' => 'height',
            'endereco-do-produto-url-tray' => 'old_url', 'endereco-do-produto' => 'old_url', 'nome-categoria' => 'categories',
        ],
        'moveshop' => [
            'identificador' => 'group', 'nome' => 'name', 'descricao-curta' => 'subtitle', 'descricao' => 'description', 'marca' => 'brand', 'ncm' => 'ncm', 'categorias' => 'categories', 'visivel' => 'published', 'destaque' => 'featured', 'sku' => 'sku', 'codigo-de-barras' => 'gtin',
            'opcao-1' => 'option1_name', 'valor-1' => 'option1_value', 'opcao-2' => 'option2_name', 'valor-2' => 'option2_value', 'opcao-3' => 'option3_name', 'valor-3' => 'option3_value', 'preco' => 'price', 'preco-promocional' => 'sale_price', 'custo' => 'cost', 'estoque' => 'stock',
            'peso' => 'weight', 'comprimento' => 'length', 'largura' => 'width', 'altura' => 'height', 'fotos' => 'images', 'foto-da-variacao' => 'variant_image', 'endereco-antigo' => 'old_url',
        ],
    ];

    private const PEOPLE = [
        'e-mail' => 'email', 'email' => 'email', 'email-do-cliente' => 'email', 'first-name' => 'first_name', 'last-name' => 'last_name', 'nome' => 'full_name', 'nome-completo' => 'full_name', 'name' => 'full_name', 'sobrenome' => 'last_name', 'nome-do-cliente' => 'full_name',
        'accepts-email-marketing' => 'accepts', 'accepts-marketing' => 'accepts', 'inscricao-para-newsletter' => 'accepts', 'newsletter' => 'accepts', 'aceita-newsletter' => 'accepts', 'aceita-receber-ofertas' => 'accepts', 'aceita-marketing' => 'accepts',
    ];

    /** Colunas que só existem numa plataforma. A primeira que bater decide. */
    private const SIGNS = [
        'nuvemshop' => [['identificador-url', 'nome']], 'shopify' => [['handle', 'title'], ['url-handle', 'title'], ['accepts-email-marketing', 'email']], 'lojaintegrada' => [['preco-cheio', 'sku'], ['sku-pai', 'tipo']],
        'tray' => [['codigo-produto', 'nome-produto'], ['codigo-do-produto-id-tray'], ['endereco-do-produto-url-tray']], 'woocommerce' => [['regular-price', 'type'], ['tipo', 'ascendente'], ['tipo', 'publicado']], 'moveshop' => [['identificador', 'nome', 'opcao-1']],
    ];

    /** @return array<string,string> campos que servem para este tipo de planilha */
    public static function fields(string $kind): array
    {
        return $kind === 'contacts' ? self::CONTACTS : self::PRODUCT;
    }

    /** @param list<string> $header */
    public static function platform(array $header): string
    {
        $slugs = array_map(self::plain(...), $header);
        foreach (self::SIGNS as $platform => $signs) {
            foreach ($signs as $sign) {
                if (!array_diff($sign, $slugs)) {
                    return $platform;
                }
            }
        }
        return 'outra';
    }

    /** @param list<string> $header @return array<int,string> posição da coluna => campo */
    public static function map(string $kind, string $platform, array $header): array
    {
        // Sem plataforma conhecida, vale o que qualquer uma delas usa.
        $known = $kind === 'contacts' ? self::PEOPLE : (self::COLUMNS[$platform] ?? self::COLUMNS['moveshop'] + self::COLUMNS['lojaintegrada'] + self::COLUMNS['tray'] + self::COLUMNS['nuvemshop'] + self::COLUMNS['woocommerce'] + ['title' => 'name']);
        $map = [];
        foreach ($header as $column => $title) {
            $slug = self::plain($title);
            $field = $known[$slug] ?? match (true) {
                $kind === 'contacts' => '',
                str_starts_with($slug, 'grade-') => 'option',
                (bool)preg_match('/^(imagem|foto)-\d{1,2}$/', $slug) => 'images',
                default => '',
            };
            if ($field !== '' && (in_array($field, self::MANY, true) || !in_array($field, $map, true))) {
                $map[$column] = $field;
            }
        }
        return $map;
    }

    /** "Peso (kg)" e "Weight value (grams)" viram o nome sem a unidade, que unit() lê à parte. */
    private static function plain(string $title): string
    {
        return str_slug((string)preg_replace('/\s*\((kg|g|lbs?|oz|cm|mm|m|in|yd|grams|gramas|quilos)\)\s*$/i', '', $title));
    }

    public static function unit(string $title): string
    {
        $slug = str_slug($title);
        return preg_match('/\((kg|g|lbs?|oz|cm|mm|m|in|yd|grams|gramas|quilos)\)\s*$/i', $title, $found) ? ['grams' => 'g', 'gramas' => 'g', 'quilos' => 'kg', 'lb' => 'lbs'][strtolower($found[1])] ?? strtolower($found[1])
            : (str_ends_with($slug, 'grams') || str_ends_with($slug, 'em-g') ? 'g' : (str_ends_with($slug, 'em-kg') ? 'kg' : ''));
    }

    /** Plataformas que escrevem 1299.90. Nas outras, ponto seguido de três números é milhar. */
    public static function dotDecimal(string $platform): bool
    {
        return in_array($platform, ['nuvemshop', 'shopify', 'woocommerce'], true);
    }

    /** Onde "A > B, C" quer dizer a subcategoria B e a categoria C. Nas outras, a célula é o nome inteiro. */
    public static function categoryTree(string $platform): bool
    {
        return !in_array($platform, ['shopify', 'tray'], true);
    }

    /** Começo do endereço de um produto na loja antiga, quando o identificador da planilha é o fim dele. */
    public static function oldPath(string $platform): string
    {
        return ['nuvemshop' => '/produtos/', 'shopify' => '/products/'][$platform] ?? '';
    }

    /** @return list<list<string>> */
    public static function template(): array
    {
        $head = ['Identificador', 'Nome', 'Descrição curta', 'Descrição', 'Marca', 'NCM', 'Categorias', 'Visível', 'Destaque', 'SKU', 'Código de barras', 'Opção 1', 'Valor 1', 'Opção 2', 'Valor 2', 'Opção 3', 'Valor 3', 'Preço', 'Preço promocional', 'Custo', 'Estoque', 'Peso (kg)', 'Comprimento (cm)', 'Largura (cm)', 'Altura (cm)', 'Fotos', 'Foto da variação', 'Endereço antigo'];
        $line = static fn(array $values): array => array_values(array_replace(array_fill_keys($head, ''), $values));
        $same = ['Identificador' => 'camiseta-exemplo', 'Opção 1' => 'Cor', 'Opção 2' => 'Tamanho', 'Preço' => '89,90', 'Peso (kg)' => '0,250', 'Comprimento (cm)' => '25', 'Largura (cm)' => '20', 'Altura (cm)' => '4'];
        return [
            $head,
            $line(['Nome' => 'Camiseta de exemplo', 'Descrição curta' => 'Algodão penteado', 'Descrição' => '<p>Apague as linhas de exemplo antes de enviar.</p>', 'Marca' => 'Minha marca', 'Categorias' => 'Roupas > Camisetas', 'Visível' => 'SIM', 'Destaque' => 'NÃO', 'SKU' => 'CAM-PRE-M', 'Valor 1' => 'Preto', 'Valor 2' => 'M', 'Preço promocional' => '69,90', 'Estoque' => '10', 'Fotos' => 'https://www.exemplo.com.br/fotos/camiseta-1.jpg, https://www.exemplo.com.br/fotos/camiseta-2.jpg', 'Endereço antigo' => '/camiseta-de-exemplo'] + $same),
            $line(['SKU' => 'CAM-PRE-G', 'Valor 1' => 'Preto', 'Valor 2' => 'G', 'Estoque' => '4'] + $same),
            $line(['Identificador' => 'caneca-exemplo', 'Nome' => 'Caneca de exemplo', 'Categorias' => 'Casa', 'Visível' => 'SIM', 'SKU' => 'CANECA-01', 'Preço' => '39,90', 'Estoque' => '20', 'Peso (kg)' => '0,400', 'Comprimento (cm)' => '12', 'Largura (cm)' => '12', 'Altura (cm)' => '12']),
        ];
    }
}
