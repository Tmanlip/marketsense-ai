import {
  Alert,
  Box,
  Button,
  CircularProgress,
  IconButton,
  List,
  ListItem,
  ListItemButton,
  ListItemText,
  Paper,
  Stack,
  Typography,
} from '@mui/material'
import DeleteOutlineIcon from '@mui/icons-material/DeleteOutline'

import type { MarketInstrument } from '../../market-explorer/types'
import { useWatchlist } from '../hooks/useWatchlist'

interface WatchlistPanelProps {
  userId: number
  onSelect: (instrument: MarketInstrument) => void
  selectedInstrumentId: number | null
}

export default function WatchlistPanel({
  userId,
  onSelect,
  selectedInstrumentId,
}: WatchlistPanelProps) {
  const watchlist = useWatchlist(userId)

  async function handleRemove(instrumentId: number) {
    try {
      await watchlist.removeItem(instrumentId)
    } catch {
      // The mutation error is displayed below.
    }
  }

  return (
    <Paper variant="outlined" sx={{ p: 3 }}>
      <Stack spacing={2}>
        <Box>
          <Typography variant="h6" fontWeight={700}>
            Watchlist
          </Typography>
          <Typography variant="body2" color="text.secondary">
            Your saved instruments. Select one to view its market history.
          </Typography>
        </Box>

        {watchlist.isLoading && (
          <Box sx={{ display: 'flex', justifyContent: 'center', py: 2 }}>
            <CircularProgress size={26} />
          </Box>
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
                Retry
              </Button>
            }
          >
            {watchlist.error instanceof Error
              ? watchlist.error.message
              : 'Unable to retrieve your watchlist.'}
          </Alert>
        )}

        {watchlist.removeError && (
          <Alert severity="error">
            {watchlist.removeError instanceof Error
              ? watchlist.removeError.message
              : 'Unable to remove this instrument from your watchlist.'}
          </Alert>
        )}

        {!watchlist.isLoading &&
          !watchlist.isError &&
          watchlist.items.length === 0 && (
            <Alert severity="info">
              Your watchlist is empty. Add instruments from the search results.
            </Alert>
          )}

        {!watchlist.isLoading && !watchlist.isError &&
          watchlist.items.length > 0 && (
            <List disablePadding>
              {watchlist.items.map((item) => {
                const instrument = item.market_instrument
                const isRemoving =
                  watchlist.isRemoving &&
                  watchlist.removingInstrumentId === instrument.id

                return (
                  <ListItem
                    key={item.market_instrument_id}
                    disablePadding
                    secondaryAction={
                      <IconButton
                        edge="end"
                        aria-label={`Remove ${instrument.provider_symbol} from watchlist`}
                        disabled={watchlist.isRemoving}
                        onClick={() => void handleRemove(instrument.id)}
                      >
                        {isRemoving
                          ? <CircularProgress size={20} />
                          : <DeleteOutlineIcon />}
                      </IconButton>
                    }
                    sx={{ pr: 6, borderRadius: 2, mb: 0.5 }}
                  >
                    <ListItemButton
                      selected={selectedInstrumentId === instrument.id}
                      onClick={() => onSelect(instrument)}
                      sx={{ borderRadius: 2 }}
                    >
                      <ListItemText
                        primary={instrument.provider_symbol}
                        secondary={`${instrument.asset.name} · ${instrument.market ?? instrument.exchange ?? 'Market not specified'} · ${instrument.provider.name}`}
                      />
                    </ListItemButton>
                  </ListItem>
                )
              })}
            </List>
          )}
      </Stack>
    </Paper>
  )
}
