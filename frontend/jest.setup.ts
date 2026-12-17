import "@testing-library/jest-dom";
import { MotionGlobalConfig } from "framer-motion";

// Animations finish instantly, so closing a lightbox removes it at once.
MotionGlobalConfig.skipAnimations = true;

// lib/api.ts reads these at import time - a value set in someone's shell
// must not change what the tests see.
delete process.env.API_URL;
delete process.env.INTERNAL_API_URL;
delete process.env.NEXT_PUBLIC_API_URL;
delete process.env.NEXT_PUBLIC_INTERNAL_API_URL;

// No test may reach the network. Use mockApi() from tests/mockApi.ts.
globalThis.fetch = async (input) => {
  throw new Error(`Unmocked request in a test: ${String(input)}`);
};
