import nextJest from "next/jest.js";

// next/jest compiles with the same SWC setup as `next build`, mocks CSS,
// images and next/font, and reads next.config.ts (images, etc.).
const createJestConfig = nextJest({ dir: "./" });

// Same timezone as the production container, so dates format identically.
process.env.TZ = "UTC";

/** @type {import('jest').Config} */
const config = {
  testEnvironment: "jsdom",
  setupFilesAfterEnv: ["<rootDir>/jest.setup.ts"],
  testMatch: ["<rootDir>/tests/**/*.test.{ts,tsx}"],
  moduleNameMapper: { "^@/(.*)$": "<rootDir>/src/$1" },
  // Every test starts from fresh mocks, in a different order each run, so
  // one test can never lean on another.
  resetMocks: true,
  restoreMocks: true,
  randomize: true,
  coverageProvider: "v8",
  collectCoverageFrom: ["src/**/*.{ts,tsx}"],
};

const jestConfig = async () => ({
  ...(await createJestConfig(config)()),
  // next/jest skips all of node_modules, but react-markdown and its many
  // dependencies only ship as ES modules, which Jest can't load uncompiled.
  transformIgnorePatterns: ["/node_modules/(next|react|react-dom)/"],
});

export default jestConfig;
