<?php
class Cammino_Payment_Model_Bol extends Mage_Payment_Model_Method_Abstract
{
    protected $_code = 'cammino_payment_bol';
    protected $_isGateway                   = true;
    protected $_canUseForMultishipping      = false;
    protected $_isInitializeNeeded          = true;
    protected $_canUseInternal              = true;
    protected $_formBlockType = 'cammino_payment/form_bol';
    protected $_infoBlockType = 'cammino_payment/info_bol';
    protected $_canOrder  = true;
    protected $_canCapture = true;

    /**
     * O boleto já foi pago no gateway - a api-payment cria a fatura via XML-RPC
     * (sales_order_invoice.create) e logo em seguida chama
     * sales_order_invoice.capture. Não há nada pra cobrar aqui, isso só existe
     * pra o capture ser aceito e a fatura ficar "Paga" (em vez de "Pendente"),
     * atualizando o total_paid do pedido.
     *
     * @param Varien_Object $payment
     * @param float $amount
     * @return $this
     */
    public function capture(Varien_Object $payment, $amount)
    {
        $transactionId = $payment->getCamminoPaymentTransactionId();
        if ($transactionId) {
            $payment->setTransactionId($transactionId);
        }
        return $this;
    }

    /**
     * @param string $paymentAction
     * @param object $stateObject
     * @return $this
     */
    public function initialize($paymentAction, $stateObject)
    {
        $payment = $this->getInfoInstance();
        $order = $payment->getOrder();

        $this->_placeOrder($payment, $order->getBaseTotalDue());

        return $this;
    }

    /**
     * @param Mage_Sales_Model_Order_Payment $payment
     * @param $amount
     * @return $this
     * @throws Mage_Core_Exception
     */
    public function _placeOrder(Mage_Sales_Model_Order_Payment $payment, $amount)
    {

        try {

            Mage::log(' --- Place Order - Cammino Payment - BOL ---', null, 'payment.log');

            $order           = $payment->getOrder();
            $items           = $order->getAllItems();
            $customer        = $order->getCustomer();
            $shippingAddress = $order->getShippingAddress();
            $billingAddress  = $order->getBillingAddress();

            $gateway = Mage::getStoreConfig("payment/cammino_payment_bol/gateway");
            if (empty(Mage::getStoreConfig("payment/cammino_payment_" . $gateway . "/active"))) {
                throw new Exception('Sem gateway de pagamento configurado ou gateway desativado.');
            }

            if($gateway == 'pagarme') {
                $gateway = $gateway . Mage::getStoreConfig("payment/cammino_payment_pagarme/version");
            }

            $requestJson = [
                "type" => "authorization",
                "store_id" => Mage::getStoreConfig("payment/cammino_payment_config/store_id"),
                "order_id" => $order->getIncrementId(),
                "status" => "pending",
                "amount" => $order->getGrandTotal(),
                "shipping_amount" => $order->getShippingAmount(),
                "discount_amount" => abs((float) $order->getDiscountAmount()) + abs((float) $order->getLoyaltytax()),
                "interest_amount" => (float) $order->getFeeAmount(),
                "method" => $gateway . "_bol",
                "session" => "",
                "customer" => [
                    "id" => $customer->getId(),
                    "name" => $customer->getFirstname() . ' ' . $customer->getLastname(),
                    "email" => $customer->getEmail(),
                    "type" => (strlen($customer->getTaxvat()) > 11) ? 'CNPJ' : 'CPF',
                    "document" => $customer->getTaxvat(),
                    "phone" => $billingAddress->getTelephone(),
                    "birthday" => $customer->getDob(),
                    "country" => "Brasil",
                    "ip" => Mage::helper('core/http')->getRemoteAddr()
                ],
                "billing" => [
                    "address1" => (!empty($billingAddress->getStreet()[0])) ? $billingAddress->getStreet()[0] : '', //rua
                    "address2" => (!empty($billingAddress->getStreet()[1])) ? $billingAddress->getStreet()[1] : '', //numero
                    "address3" => (!empty($billingAddress->getStreet()[2])) ? $billingAddress->getStreet()[2] : '', //complemento
                    "address4" => (!empty($billingAddress->getStreet()[3])) ? $billingAddress->getStreet()[3] : '', //bairro
                    "city" => $billingAddress->getCity(),
                    "region" => self::getRegionSigla($billingAddress->getRegion()),
                    "country" => "Brasil",
                    "zipcode" => str_replace('-', '', $billingAddress->getPostcode()),
                ],
                "shipping" => [
                    "address1" => (!empty($shippingAddress->getStreet()[0])) ? $shippingAddress->getStreet()[0] : '', //rua
                    "address2" => (!empty($shippingAddress->getStreet()[1])) ? $shippingAddress->getStreet()[1] : '', //numero
                    "address3" => (!empty($shippingAddress->getStreet()[2])) ? $shippingAddress->getStreet()[2] : '', //complemento
                    "address4" => (!empty($shippingAddress->getStreet()[3])) ? $shippingAddress->getStreet()[3] : '', //bairro
                    "city" => $shippingAddress->getCity(),
                    "region" => self::getRegionSigla($shippingAddress->getRegion()),
                    "country" => "Brasil",
                    "zipcode" => str_replace('-', '', $shippingAddress->getPostcode()),
                ],
                "items" => [],
                "ip" => ""
            ];

            if($gateway == 'sicoob') {
                $requestJson['tipo_juros'] = Mage::getStoreConfig("payment/cammino_payment_sicoob/tipo_juros");
                $requestJson['tipo_multa'] = Mage::getStoreConfig("payment/cammino_payment_sicoob/tipo_multa");
                $requestJson['valor_juros'] = Mage::getStoreConfig("payment/cammino_payment_sicoob/valor_juros");
                $requestJson['valor_multa'] = Mage::getStoreConfig("payment/cammino_payment_sicoob/valor_multa");
            }

            foreach ($items as $item) {
                $requestJson["items"][] = [
                    "sku" => $item->getSku(),
                    "name" => $item->getName(),
                    "price" => $item->getPrice(),
                    "qty" => $item->getQtyOrdered()
                ];
            }

            $jsonBody = json_encode($requestJson);

            Mage::log('REQUEST::: ' . $jsonBody, null, 'payment.log');

            $url = Mage::getStoreConfig("payment/cammino_payment_config/api_url") . '/transactions';
            $curl = curl_init($url);
            curl_setopt($curl, CURLOPT_CUSTOMREQUEST, 'POST');
            curl_setopt($curl, CURLOPT_POSTFIELDS, $jsonBody);
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($curl, CURLOPT_HTTPHEADER, array(
                'Content-Type: application/json',
                'Content-Length: ' . strlen($jsonBody),
                'apikey: ' . Mage::getStoreConfig("payment/cammino_payment_config/api_key")
            ));
            $response = curl_exec($curl);
            $responseArray = json_decode($response, true);
            curl_close($curl);

            Mage::log('RESPONSE::: ' . $response, null, 'payment.log');

            if ($responseArray['status'] == 'error') {
                Mage::throwException('Erro no pagamento: ' . $responseArray['message']);
                throw new Exception('Erro no pagamento: ' . $responseArray['message']);
            }


            if ($gateway == 'sicoob') {
                $bin = base64_decode($responseArray['url'], true);
                if (strpos($bin, '%PDF') !== 0) {
                  throw new Exception('Missing the PDF file signature');
                }
                $dirPath = Mage::getBaseDir('media') . DS . 'payment';
                $filepath   = $dirPath . DS . $responseArray['transaction_id'] . '.pdf';
                file_put_contents($filepath, $bin);
                $payment
                    ->setCamminoPaymentTransactionId($responseArray['transaction_id'])
                    ->setCamminoPaymentDigitableLine($responseArray['digitable_line'])
                    ->setCamminoPaymentUrl(Mage::getBaseUrl(Mage_Core_Model_Store::URL_TYPE_WEB) . 'media/payment/' . $responseArray['transaction_id'] . '.pdf')
                    ->save();
            } else {
                $payment
                    ->setCamminoPaymentTransactionId($responseArray['transaction_id'])
                    ->setCamminoPaymentDigitableLine($responseArray['digitable_line'])
                    ->setCamminoPaymentUrl($responseArray['url'])
                    ->save();
            }


            return $this;
            
        } catch (Mage_Core_Exception $e) {
            Mage::throwException($e->getMessage());
            Mage::log('erro: ' . $e->getMessage(), null, 'payment.log');
        } catch (Exception $e) {
            Mage::throwException($e->getMessage());
            Mage::log('erro: ' . $e->getMessage(), null, 'payment.log');
        }

    }

    private function getRegionSigla($needle)
    {
        $regions = [
            ["Sigla" => "AC", "Nome" => "Acre"],
            ["Sigla" => "AL", "Nome" => "Alagoas"],
            ["Sigla" => "AP", "Nome" => "Amapá"],
            ["Sigla" => "AM", "Nome" => "Amazonas"],
            ["Sigla" => "BA", "Nome" => "Bahia"],
            ["Sigla" => "CE", "Nome" => "Ceará"],
            ["Sigla" => "DF", "Nome" => "Distrito Federal"],
            ["Sigla" => "ES", "Nome" => "Espírito Santo"],
            ["Sigla" => "GO", "Nome" => "Goiás"],
            ["Sigla" => "MA", "Nome" => "Maranhão"],
            ["Sigla" => "MT", "Nome" => "Mato Grosso"],
            ["Sigla" => "MS", "Nome" => "Mato Grosso do Sul"],
            ["Sigla" => "MG", "Nome" => "Minas Gerais"],
            ["Sigla" => "PA", "Nome" => "Pará"],
            ["Sigla" => "PB", "Nome" => "Paraíba"],
            ["Sigla" => "PR", "Nome" => "Paraná"],
            ["Sigla" => "PE", "Nome" => "Pernambuco"],
            ["Sigla" => "PI", "Nome" => "Piauí"],
            ["Sigla" => "RJ", "Nome" => "Rio de Janeiro"],
            ["Sigla" => "RN", "Nome" => "Rio Grande do Norte"],
            ["Sigla" => "RS", "Nome" => "Rio Grande do Sul"],
            ["Sigla" => "RO", "Nome" => "Rondônia"],
            ["Sigla" => "RR", "Nome" => "Roraima"],
            ["Sigla" => "SC", "Nome" => "Santa Catarina"],
            ["Sigla" => "SP", "Nome" => "São Paulo"],
            ["Sigla" => "SE", "Nome" => "Sergipe"],
            ["Sigla" => "TO", "Nome" => "Tocantins"]
        ];
        $sigla = '';
        foreach ($regions as $region) {
            if ($region['Nome'] == $needle) {
                $sigla = $region['Sigla'];
            }
        }
        return $sigla;
    }
}
