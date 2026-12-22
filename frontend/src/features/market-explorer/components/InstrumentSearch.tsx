
import { useState, type FormEvent } from 'react'

import {
  Alert,
  Box,
  Button,
  Chip,
  CircularProgress,
  FormControl,
  InputLabel,
  List,
  ListItem,
  ListItemButton,
  ListItemText,
  MenuItem,
  Pagination,
  Paper,
  Select,
  Stack,
  TextField,
  Typography,
} from '@mui/material'

import { useInstruments } from '../hooks/useInstruments'
import {
  useDiscoveryRun,
  useStartDiscovery,
} from '../hooks/useDiscovery'

import type {
  DiscoveryRequest,
  MarketInstrument,
} from '../types'
import { useWatchlist } from '../../watchlist/hooks/useWatchlist'

interface InstrumentSearchProps {
  userId: number
  onSelect: (instrument: MarketInstrument) => void
  selectedInstrumentId: number | null
}

type DiscoveryMode = 'stocks' | 'etf' | 'keyword' | 'pairs'

const stockMarkets = ['HK', 'US', 'MY']
const etfMarkets = ['HK', 'US', 'JP', 'AU', 'SG', 'CA', 'MY', 'CN']

export default function InstrumentSearch({
  userId,
  onSelect,
  selectedInstrumentId,
}: InstrumentSearchProps) {
  const [searchInput, setSearchInput] = useState('')
  const [searchTerm, setSearchTerm] = useState('')

  const [providerFilter, setProviderFilter] =
    useState<'all' | 'moomoo' | 'luno'>('all')
  const [marketFilter, setMarketFilter] = useState('all')
  const [assetTypeFilter, setAssetTypeFilter] = useState('all')

  const [page, setPage] = useState(1)

  const [provider, setProvider] = useState<'moomoo' | 'luno'>('moomoo')
  const [discoveryMode, setDiscoveryMode] =
    useState<DiscoveryMode>('stocks')
  const [market, setMarket] = useState('MY')
  const [keyword, setKeyword] = useState('')
  const [pairInput, setPairInput] = useState('')
  const [discoveryRunId, setDiscoveryRunId] =
    useState<number | null>(null)
  const [watchlistFeedback, setWatchlistFeedback] =
    useState<{ message: string; severity: 'success' | 'error' } | null>(
      null,
    )

  const {
    data,
    isLoading,
    isError,
    error,
  } = useInstruments({
    q: searchTerm || undefined,
    provider: providerFilter === 'all'
      ? undefined
      : providerFilter,
    market: marketFilter === 'all' ? undefined : marketFilter,
    asset_type: assetTypeFilter === 'all'
      ? undefined
      : assetTypeFilter,
    per_page: 20,
    page,
  })

  const startDiscovery = useStartDiscovery()
  const discoveryRun = useDiscoveryRun(discoveryRunId)
  const watchlist = useWatchlist(userId)

  function handleSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setPage(1)
    setSearchTerm(searchInput.trim())
  }

  function handleProviderChange(value: 'moomoo' | 'luno') {
    setProvider(value)

    if (value === 'luno') {
      setDiscoveryMode('pairs')
    } else {
      setDiscoveryMode('stocks')
    }

    setMarket('MY')
  }

  async function handleDiscovery(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()

    let payload: DiscoveryRequest

    if (provider === 'luno') {
      const pairs = pairInput
        .split(',')
        .map((pair) => pair.trim().toUpperCase())
        .filter(Boolean)

      payload = {
        provider: 'luno',
        pairs: pairs.length > 0 ? pairs : undefined,
      }
    } else if (discoveryMode === 'stocks') {
      payload = {
        provider: 'moomoo',
        market: market as DiscoveryRequest['market'],
      }
    } else if (discoveryMode === 'etf') {
      payload = {
        provider: 'moomoo',
        category: 'etf',
        market: market as DiscoveryRequest['market'],
      }
    } else {
      payload = {
        provider: 'moomoo',
        keyword: keyword.trim(),
        page_size: 10,
      }
    }

    try {
      const result = await startDiscovery.mutateAsync(payload)
      setDiscoveryRunId(result.run_id)
    } catch {
      // The mutation error is displayed below.
    }
  }

  async function handleWatchlistToggle(instrument: MarketInstrument) {
    setWatchlistFeedback(null)
    const isSaved = watchlist.items.some(
      (item) => item.market_instrument_id === instrument.id,
    )

    try {
      if (isSaved) {
        await watchlist.removeItem(instrument.id)
        setWatchlistFeedback(
          {
            message: `${instrument.provider_symbol} removed from your watchlist.`,
            severity: 'success',
          },
        )
      } else {
        await watchlist.addItem(instrument.id)
        setWatchlistFeedback(
          {
            message: `${instrument.provider_symbol} added to your watchlist.`,
            severity: 'success',
          },
        )
      }
    } catch (mutationError) {
      setWatchlistFeedback(
        {
          message: mutationError instanceof Error
            ? mutationError.message
            : 'Unable to update your watchlist.',
          severity: 'error',
        },
      )
    }
  }

  const currentDiscovery = discoveryRun.data
  const discoveryStatus = currentDiscovery?.status

  const isDiscoveryActive =
    discoveryStatus === 'queued' ||
    discoveryStatus === 'running'

  const discoverySeverity =
    discoveryStatus === 'succeeded'
      ? 'success'
      : discoveryStatus === 'failed'
        ? 'error'
        : 'info'

  return (
    <Paper variant="outlined" sx={{ p: 3 }}>
      <Stack spacing={3}>
        {/* Instrument search */}
        <Box>
          <Typography variant="h6" fontWeight={700}>
            Instrument Search
          </Typography>

          <Typography variant="body2" color="text.secondary">
            Search your persisted market instruments.
          </Typography>
        </Box>

        <Box component="form" onSubmit={handleSearch}>
          <Stack
            direction={{ xs: 'column', sm: 'row' }}
            spacing={1.5}
          >
            <TextField
              fullWidth
              size="small"
              label="Symbol or company name"
              placeholder="e.g. AAPL, 1155, Bitcoin"
              value={searchInput}
              onChange={(event) =>
                setSearchInput(event.target.value)
              }
            />

            <Button
              type="submit"
              variant="contained"
              disabled={isLoading}
            >
              Search
            </Button>
          </Stack>
        </Box>

        <Stack
          direction={{ xs: 'column', sm: 'row' }}
          spacing={1.5}
        >
          <FormControl fullWidth size="small">
            <InputLabel id="instrument-provider-filter-label">
              Provider
            </InputLabel>
            <Select
              labelId="instrument-provider-filter-label"
              value={providerFilter}
              label="Provider"
              onChange={(event) => {
                setProviderFilter(
                  event.target.value as 'all' | 'moomoo' | 'luno',
                )
                setPage(1)
              }}
            >
              <MenuItem value="all">All providers</MenuItem>
              <MenuItem value="moomoo">Moomoo</MenuItem>
              <MenuItem value="luno">Luno</MenuItem>
            </Select>
          </FormControl>

          <FormControl fullWidth size="small">
            <InputLabel id="instrument-market-filter-label">
              Market
            </InputLabel>
            <Select
              labelId="instrument-market-filter-label"
              value={marketFilter}
              label="Market"
              onChange={(event) => {
                setMarketFilter(event.target.value)
                setPage(1)
              }}
            >
              <MenuItem value="all">All markets</MenuItem>
              {['Luno', 'MY', 'US', 'HK', 'JP', 'AU', 'SG', 'CA', 'CN']
                .map((marketCode) => (
                  <MenuItem key={marketCode} value={marketCode}>
                    {marketCode}
                  </MenuItem>
                ))}
            </Select>
          </FormControl>

          <FormControl fullWidth size="small">
            <InputLabel id="instrument-asset-type-filter-label">
              Asset type
            </InputLabel>
            <Select
              labelId="instrument-asset-type-filter-label"
              value={assetTypeFilter}
              label="Asset type"
              onChange={(event) => {
                setAssetTypeFilter(event.target.value)
                setPage(1)
              }}
            >
              <MenuItem value="all">All asset types</MenuItem>
              <MenuItem value="stock">Stocks</MenuItem>
              <MenuItem value="crypto">Crypto</MenuItem>
            </Select>
          </FormControl>
        </Stack>

        {/* Catalogue discovery */}
        <Box>
          <Typography variant="h6" fontWeight={700}>
            Instrument Catalogue Discovery
          </Typography>

          <Typography variant="body2" color="text.secondary">
            Discover instruments exposed by your connected market data
            providers and add them to your local catalogue.
          </Typography>
        </Box>

        <Box component="form" onSubmit={handleDiscovery}>
          <Stack spacing={2}>
            <FormControl fullWidth size="small">
              <InputLabel id="discovery-provider-label">
                Provider
              </InputLabel>

              <Select
                labelId="discovery-provider-label"
                value={provider}
                label="Provider"
                onChange={(event) =>
                  handleProviderChange(
                    event.target.value as 'moomoo' | 'luno',
                  )
                }
              >
                <MenuItem value="moomoo">Moomoo</MenuItem>
                <MenuItem value="luno">Luno</MenuItem>
              </Select>
            </FormControl>

            {provider === 'moomoo' && (
              <>
                <FormControl fullWidth size="small">
                  <InputLabel id="discovery-mode-label">
                    Discovery type
                  </InputLabel>

                  <Select
                    labelId="discovery-mode-label"
                    value={discoveryMode}
                    label="Discovery type"
                    onChange={(event) => {
                      setDiscoveryMode(
                        event.target.value as DiscoveryMode,
                      )
                    }}
                  >
                    <MenuItem value="stocks">
                      Stock catalogue
                    </MenuItem>
                    <MenuItem value="etf">
                      ETF catalogue
                    </MenuItem>
                    <MenuItem value="keyword">
                      Keyword search
                    </MenuItem>
                  </Select>
                </FormControl>

                {discoveryMode !== 'keyword' ? (
                  <FormControl fullWidth size="small">
                    <InputLabel id="discovery-market-label">
                      Market
                    </InputLabel>

                    <Select
                      labelId="discovery-market-label"
                      value={market}
                      label="Market"
                      onChange={(event) =>
                        setMarket(event.target.value)
                      }
                    >
                      {(discoveryMode === 'etf'
                        ? etfMarkets
                        : stockMarkets
                      ).map((item) => (
                        <MenuItem key={item} value={item}>
                          {item}
                        </MenuItem>
                      ))}
                    </Select>
                  </FormControl>
                ) : (
                  <TextField
                    fullWidth
                    required
                    size="small"
                    label="Search keyword"
                    placeholder="e.g. Apple, Maybank, Microsoft"
                    value={keyword}
                    onChange={(event) =>
                      setKeyword(event.target.value)
                    }
                  />
                )}
              </>
            )}

            {provider === 'luno' && (
              <TextField
                fullWidth
                size="small"
                label="Trading pairs (optional)"
                placeholder="e.g. XBTMYR, ETHMYR"
                helperText="Separate multiple pairs with commas. Leave empty to use the provider's default discovery behaviour."
                value={pairInput}
                onChange={(event) =>
                  setPairInput(event.target.value)
                }
              />
            )}

            <Button
              type="submit"
              variant="contained"
              disabled={startDiscovery.isPending}
            >
              {startDiscovery.isPending
                ? 'Submitting...'
                : 'Start Discovery'}
            </Button>
          </Stack>
        </Box>

        {startDiscovery.isError && (
          <Alert severity="error">
            {startDiscovery.error instanceof Error
              ? startDiscovery.error.message
              : 'Unable to start instrument discovery.'}
          </Alert>
        )}

        {discoveryRun.isError && (
          <Alert severity="error">
            Unable to retrieve discovery status. Please try refreshing
            the page.
          </Alert>
        )}

        {currentDiscovery && (
          <Alert severity={discoverySeverity}>
            <Stack spacing={1}>
              <Typography fontWeight={700}>
                Discovery #{currentDiscovery.run_id} ·{' '}
                {currentDiscovery.provider.toUpperCase()}
                {currentDiscovery.market
                  ? ` · ${currentDiscovery.market}`
                  : ''}
                {currentDiscovery.category
                  ? ` · ${currentDiscovery.category.toUpperCase()}`
                  : ''}
              </Typography>

              <Typography variant="body2">
                Status: {currentDiscovery.status.toUpperCase()}
              </Typography>

              {(discoveryStatus === 'succeeded' ||
                discoveryStatus === 'failed') && (
                <Typography variant="body2">
                  Persisted: {currentDiscovery.persisted_count} /{' '}
                  {currentDiscovery.total_count}
                </Typography>
              )}

              {currentDiscovery.error_code && (
                <Typography variant="body2">
                  Error: {currentDiscovery.error_code}
                </Typography>
              )}

              {isDiscoveryActive && (
                <Stack
                  direction="row"
                  spacing={1}
                  alignItems="center"
                >
                  <CircularProgress size={16} />
                  <Typography variant="caption">
                    Waiting for the background worker...
                  </Typography>
                </Stack>
              )}
            </Stack>
          </Alert>
        )}

        <Box>
          <Typography variant="subtitle2" color="text.secondary">
            Persisted catalogue
          </Typography>
        </Box>

        {isLoading && (
          <Box sx={{ display: 'flex', justifyContent: 'center', py: 3 }}>
            <CircularProgress size={28} />
          </Box>
        )}

        {isError && (
          <Alert severity="error">
            {error instanceof Error
              ? error.message
              : 'Unable to retrieve market instruments.'}
          </Alert>
        )}

        {watchlist.isError && (
          <Alert
            severity="error"
            action={
              <Button
                color="inherit"
                size="small"
                onClick={() => void watchlist.refetch()}
              >
                Retry watchlist
              </Button>
            }
          >
            Unable to check saved instruments. Watchlist actions are
            unavailable until it can be loaded.
          </Alert>
        )}

        {watchlistFeedback && (
          <Alert
            severity={watchlistFeedback.severity}
            onClose={() => setWatchlistFeedback(null)}
          >
            {watchlistFeedback.message}
          </Alert>
        )}

        {!isLoading && !isError && (
          <>
            <Typography variant="caption" color="text.secondary">
              Showing {data?.from ?? 0}–{data?.to ?? 0} of{' '}
              {data?.total ?? 0} instruments
            </Typography>

            {data?.data.length === 0 ? (
              <Alert severity="info">
                No matching instruments found.
              </Alert>
            ) : (
              <List disablePadding>
                {data?.data.map((instrument) => {
                  const availability = !instrument.active
                    ? 'Inactive'
                    : instrument.provider.enabled
                      ? 'Available'
                      : 'Provider disabled'
                  const isSaved = watchlist.items.some(
                    (item) =>
                      item.market_instrument_id === instrument.id,
                  )
                  const isWatchlistMutationPending =
                    watchlist.isAdding || watchlist.isRemoving
                  const isUpdatingThisInstrument =
                    (watchlist.isAdding &&
                      watchlist.addingInstrumentId === instrument.id) ||
                    (watchlist.isRemoving &&
                      watchlist.removingInstrumentId === instrument.id)

                  return (
                    <ListItem
                      key={instrument.id}
                      disablePadding
                      secondaryAction={
                        <Button
                          size="small"
                          variant={isSaved ? 'outlined' : 'text'}
                          aria-label={
                            isSaved
                              ? `Remove ${instrument.provider_symbol} from watchlist`
                              : `Add ${instrument.provider_symbol} to watchlist`
                          }
                          disabled={
                            watchlist.isLoading ||
                            watchlist.isError ||
                            isWatchlistMutationPending
                          }
                          onClick={() =>
                            void handleWatchlistToggle(instrument)
                          }
                        >
                          {isUpdatingThisInstrument
                            ? 'Saving...'
                            : isSaved
                              ? 'Remove'
                              : 'Add to watchlist'}
                        </Button>
                      }
                      sx={{
                        pr: 19,
                        mb: 0.5,
                      }}
                    >
                      <ListItemButton
                        selected={selectedInstrumentId === instrument.id}
                        onClick={() => onSelect(instrument)}
                        sx={{ borderRadius: 2 }}
                      >
                        <ListItemText
                          primary={
                            <Stack
                              direction="row"
                              spacing={1}
                              alignItems="center"
                              flexWrap="wrap"
                            >
                              <Typography fontWeight={700}>
                                {instrument.provider_symbol}
                              </Typography>

                              <Chip
                                size="small"
                                label={instrument.provider.code.toUpperCase()}
                              />

                              <Chip
                                size="small"
                                variant="outlined"
                                label={instrument.quote_currency ?? '—'}
                              />

                              {isSaved && (
                                <Chip
                                  size="small"
                                  color="primary"
                                  label="Watchlist"
                                />
                              )}

                              <Chip
                                size="small"
                                color={availability === 'Available' ? 'success' : 'default'}
                                label={availability}
                              />
                            </Stack>
                          }
                          secondary={`${instrument.asset.name} · ${instrument.asset.asset_type} · ${instrument.market ?? instrument.exchange ?? 'Market not specified'}`}
                        />
                      </ListItemButton>
                    </ListItem>
                  )
                })}
              </List>
            )}

              {data && data.last_page > 1 && (
                <Stack spacing={1} alignItems="center" sx={{ mt: 2 }}>
                  <Pagination
                    count={data.last_page}
                    page={page}
                    onChange={(_, nextPage) => setPage(nextPage)}
                    color="primary"
                    shape="rounded"
                  />

                  <Typography variant="caption" color="text.secondary">
                    Page {data.current_page} of {data.last_page}
                  </Typography>
                </Stack>
              )}
          </>
        )}
      </Stack>
    </Paper>
  )
}
