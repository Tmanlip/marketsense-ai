from datetime import datetime, timezone
from fastapi import FastAPI
from pydantic import BaseModel

app = FastAPI(
    title="MarketSense AI Forecasting Service",
    version="0.1.0",
    description="Internal analytics and forecasting service. Phase 1 foundation only.",
)

class ServiceStatus(BaseModel):
    status: str
    service: str
    timestamp: datetime

@app.get("/", response_model=ServiceStatus)
def root() -> ServiceStatus:
    return ServiceStatus(
        status="running",
        service="marketsense-forecasting",
        timestamp=datetime.now(timezone.utc),
    )

@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok", "service": "forecasting"}

@app.get("/api/v1/system/info")
def system_info() -> dict[str, str]:
    return {
        "service": "MarketSense AI Forecasting",
        "version": "0.1.0",
        "phase": "1-foundation",
        "forecasting_enabled": "false",
        "message": "Forecast endpoints will be implemented after market-data ingestion.",
    }
