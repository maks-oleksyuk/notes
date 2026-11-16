<?php

declare(strict_types=1);

namespace App\Tests\Integration\Form\User;

use App\Entity\User;
use App\Form\User\RegistrationFormType;
use Karser\Recaptcha3Bundle\Form\Recaptcha3Type;
use Karser\Recaptcha3Bundle\ReCaptcha\ReCaptcha;
use Karser\Recaptcha3Bundle\ReCaptcha\RequestMethod;
use Karser\Recaptcha3Bundle\ReCaptcha\RequestParameters;
use Karser\Recaptcha3Bundle\Services\IpResolverInterface;
use Karser\Recaptcha3Bundle\Validator\Constraints\Recaptcha3Validator;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;

#[AllowMockObjectsWithoutExpectations]
#[CoversClass(RegistrationFormType::class)]
final class RegistrationFormTypeTest extends TypeTestCase
{
    public const string HUMAN_TOKEN = 'human';

    /**
     * reCAPTCHA is enabled, and the fake Google endpoint accepts only HUMAN_TOKEN.
     *
     * @return array<PreloadedExtension|ValidatorExtension>
     */
    #[\Override]
    protected function getExtensions(): array
    {
        $recaptcha = new ReCaptcha('secret', new class implements RequestMethod {
            public function submit(RequestParameters $params): string
            {
                return json_encode([
                    'success' => RegistrationFormTypeTest::HUMAN_TOKEN === $params->toArray()['response'],
                    'score' => 0.9,
                ], \JSON_THROW_ON_ERROR);
            }
        });

        $validator = Validation::createValidatorBuilder()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                Recaptcha3Validator::class => new Recaptcha3Validator($recaptcha, true, $this->createStub(IpResolverInterface::class)),
            ]))
            ->getValidator();

        return [
            new PreloadedExtension([new Recaptcha3Type('site-key', 'www.google.com', true)], []),
            new ValidatorExtension($validator),
        ];
    }

    public function testFormFieldsExistAndHaveCorrectAttributes(): void
    {
        $view = $this->factory->create(RegistrationFormType::class, new User())->createView();

        $this->assertFieldAttributes($view->children['username'], [
            'autofocus' => true,
            'autocomplete' => 'username',
        ]);
        $this->assertFieldAttributes($view->children['password']->children['first'], [
            'autocomplete' => 'new-password',
            'placeholder' => 'Create a password',
        ]);
        $this->assertFieldAttributes($view->children['password']->children['second'], [
            'autocomplete' => 'new-password',
            'placeholder' => 'Confirm your password',
        ]);
    }

    public function testSubmitValidData(): void
    {
        $form = $this->submitRegistrationForm('Valid123!');

        $this->assertTrue($form->isSynchronized());
        $this->assertTrue($form->isValid());
    }

    public function testRejectsBotCaptchaToken(): void
    {
        $form = $this->factory->create(RegistrationFormType::class);
        $form->submit([
            'username' => 'test_user',
            'password' => ['first' => 'Valid123!', 'second' => 'Valid123!'],
            'captcha' => 'bot',
        ]);

        $this->assertFalse($form->isValid());
        $this->assertStringContainsString('Our robot detector is suspicious. Try again.', (string) $form->getErrors());
    }

    public function testCaptchaFieldRendersRegisterAction(): void
    {
        $view = $this->factory->create(RegistrationFormType::class)->createView();

        $this->assertSame('register', $view->children['captcha']->vars['action_name']);
    }

    public function testPasswordTooShort(): void
    {
        $this->assertPasswordInvalid('Short1!', 'Password should be at least 8 characters');
    }

    public function testPasswordNoUppercase(): void
    {
        $this->assertPasswordInvalid('lowercase1!', 'Password should include at least one uppercase letter.');
    }

    public function testPasswordNoLowercase(): void
    {
        $this->assertPasswordInvalid('UPPERCASE1!', 'Password should include at least one lowercase letter.');
    }

    public function testPasswordNoDigit(): void
    {
        $this->assertPasswordInvalid('NoDigitPass', 'Password should include at least one number.');
    }

    public function testPasswordNoSpecialCharacter(): void
    {
        $this->assertPasswordInvalid('NoSpecial123', 'Password should include at least one special character.');
    }

    public function testPasswordMismatch(): void
    {
        $form = $this->factory->create(RegistrationFormType::class);
        $form->submit([
            'username' => 'test_user',
            'password' => [
                'first' => 'Mismatch1!',
                'second' => 'Mismatch2!',
            ],
            'captcha' => self::HUMAN_TOKEN,
        ]);

        $this->assertFalse($form->isValid());
        $this->assertGreaterThan(0, $form->get('password')->getErrors(true)->count());
    }

    /**
     * @return FormInterface<?User>
     */
    private function submitRegistrationForm(string $password): FormInterface
    {
        $form = $this->factory->create(RegistrationFormType::class);
        $form->submit([
            'username' => 'test_user',
            'password' => [
                'first' => $password,
                'second' => $password,
            ],
            'captcha' => self::HUMAN_TOKEN,
        ]);

        return $form;
    }

    private function assertPasswordInvalid(string $password, string $expectedError): void
    {
        $form = $this->submitRegistrationForm($password);
        $this->assertFalse($form->isValid());
        $this->assertStringContainsString($expectedError, (string) $form->get('password')->getErrors(true));
    }

    /**
     * @param array<string, string|bool> $expected
     */
    private function assertFieldAttributes(FormView $fieldView, array $expected): void
    {
        $this->assertIsArray($fieldView->vars['attr']);
        $this->assertSame($expected, array_intersect_key($fieldView->vars['attr'], $expected));
    }
}
