
import { useState, type FormEvent } from 'react'

import {
  Alert,
  Box,
  Button,
  Chip,
  CircularProgress,
  List,
  ListItemButton,
  ListItemText,
  Paper,
  Stack,
  TextField,
  Typography,
} from '@mui/material'

import { useInstruments } from '../hooks/useInstruments'
import type { MarketInstrument } from '../types'

interface InstrumentSearchProps {
  onSelect: (instrument: MarketInstrument) => void
  selectedInstrumentId: number | null
}

export default function InstrumentSearch({
  onSelect,
  selectedInstrumentId,
}: InstrumentSearchProps) {
  const [searchInput, setSearchInput] = useState('')
  const [searchTerm, setSearchTerm] = useState('')

    const {
    data,
    isLoading,
    isError,
    error,
    } = useInstruments({
    q: searchTerm || undefined,
    per_page: 20,
    active: true,
    })

  function handleSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setSearchTerm(searchInput.trim())
  }

  return (
    <Paper variant="outlined" sx={{ p: 3 }}>
      <Stack spacing={2}>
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

        {!isLoading && !isError && (
          <>
            <Typography variant="caption" color="text.secondary">
              {data?.total ?? 0} instruments found
            </Typography>

            {data?.data.length === 0 ? (
              <Alert severity="info">
                No matching instruments found.
              </Alert>
            ) : (
              <List disablePadding>
                {data?.data.map((instrument) => (
                  <ListItemButton
                    key={instrument.id}
                    selected={
                      selectedInstrumentId === instrument.id
                    }
                    onClick={() => onSelect(instrument)}
                    sx={{
                      borderRadius: 2,
                      mb: 0.5,
                    }}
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
                            label={instrument.quote_currency}
                          />
                        </Stack>
                      }
                      secondary={`${instrument.asset.name} · ${instrument.asset.asset_type} · ${instrument.exchange ?? 'No exchange specified'}`}
                    />
                  </ListItemButton>
                ))}
              </List>
            )}
          </>
        )}
      </Stack>
    </Paper>
  )
}
