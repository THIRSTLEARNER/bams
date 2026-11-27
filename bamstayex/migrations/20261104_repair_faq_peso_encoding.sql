USE bamstay_onboarding;

UPDATE public_faqs
SET answer = REPLACE(
  answer,
  CONVERT(0xC3A2E2809AC2B1 USING utf8mb4),
  CONVERT(0xE282B1 USING utf8mb4)
)
WHERE answer LIKE CONCAT(
  '%',
  CONVERT(0xC3A2E2809AC2B1 USING utf8mb4),
  '%'
);
