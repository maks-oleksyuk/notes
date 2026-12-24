import { z } from 'zod';

export const authTokensSchema = z.object({
  accessToken: z.string().min(1),
  refreshToken: z.string().min(1),
});

export const authUserSchema = z.object({
  id: z.number(),
  username: z.string(),
  email: z.string(),
  firstName: z.string(),
  lastName: z.string(),
  gender: z.string(),
  image: z.string(),
});

export const loginResponseSchema = authUserSchema.extend(
  authTokensSchema.shape,
);
export type LoginResponse = z.infer<typeof loginResponseSchema>;
