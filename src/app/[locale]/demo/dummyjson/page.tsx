// biome-ignore-all lint/style/noJsxLiterals: dev-only, English-only demo page for the http-client — not user-facing UI, so not worth translating.
'use client';

import {
  Alert,
  Badge,
  Button,
  Container,
  Group,
  Paper,
  Select,
  Stack,
  Table,
  Text,
  Title,
} from '@mantine/core';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';

import { productsQueries } from '@/lib/api/dummyjson';

const PAGE_SIZE = 15;

export default function DummyJsonDemoPage() {
  const [page, setPage] = useState(0);
  const [sortBy, setSortBy] = useState<'title' | 'price'>('title');

  // A real `useQuery` off the client's own `queryOptions` factory, cached/deduped/
  // staleTime'd by TanStack exactly like a real page would use it.
  const productsQuery = useQuery(
    productsQueries.list(page * PAGE_SIZE, PAGE_SIZE),
  );

  const products = [...(productsQuery.data?.products ?? [])].sort((a, b) =>
    sortBy === 'price' ? a.price - b.price : a.title.localeCompare(b.title),
  );
  const total = productsQuery.data?.total ?? 0;

  return (
    <Container py='xl' size='sm'>
      <Stack gap='xl'>
        <Stack gap={4}>
          <Title order={1}>dummyjson.com — http-client demo</Title>
          <Text c='dimmed' size='sm'>
            A real, live backend through the http-client and TanStack Query&apos;s
            `useQuery`, no mocks. Sign-in (Better Auth, token in the session
            cookie) is on /demo/auth.
          </Text>
        </Stack>

        <Stack gap='sm'>
          <Title order={2} size='h3'>
            Products (public, no token)
          </Title>
          <Group gap='xs'>
            <Button
              disabled={productsQuery.isFetching || page === 0}
              onClick={() => setPage((p) => p - 1)}
              size='xs'
              variant='default'
            >
              ← Prev
            </Button>
            <Button
              disabled={productsQuery.isFetching}
              loading={productsQuery.isFetching}
              onClick={() => productsQuery.refetch()}
              size='xs'
              variant='default'
            >
              Reload
            </Button>
            <Button
              disabled={
                productsQuery.isFetching || (page + 1) * PAGE_SIZE >= total
              }
              onClick={() => setPage((p) => p + 1)}
              size='xs'
              variant='default'
            >
              Next →
            </Button>
            <Badge color='gray' variant='light'>
              {total} total
            </Badge>
            <Select
              allowDeselect={false}
              aria-label='Sort by'
              data={[
                { value: 'title', label: 'Sort: Title' },
                { value: 'price', label: 'Sort: Price' },
              ]}
              onChange={(value) => setSortBy(value as 'title' | 'price')}
              size='xs'
              value={sortBy}
              w={140}
            />
          </Group>
          <Paper radius='md' withBorder>
            <Table highlightOnHover striped>
              <Table.Tbody>
                {products.map((product) => (
                  <Table.Tr key={product.id}>
                    <Table.Td>{product.title}</Table.Td>
                    <Table.Td ta='right'>${product.price}</Table.Td>
                  </Table.Tr>
                ))}
              </Table.Tbody>
            </Table>
          </Paper>
        </Stack>

        {productsQuery.error ? (
          <Alert color='red' variant='light'>
            {productsQuery.error.message}
          </Alert>
        ) : null}
      </Stack>
    </Container>
  );
}
