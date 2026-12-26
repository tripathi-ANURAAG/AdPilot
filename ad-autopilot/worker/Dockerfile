FROM python:3.12-slim
WORKDIR /app
ENV TZ=UTC PYTHONUNBUFFERED=1 PYTHONDONTWRITEBYTECODE=1
COPY requirements.txt worker/requirements.txt
RUN python -m pip install --no-cache-dir -r worker/requirements.txt
COPY daily_autopilot.py worker/
USER 10001
ENTRYPOINT ["python", "worker/daily_autopilot.py"]
