#!/usr/bin/env python3

import asyncio
import logging
import sys
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

from tornado.httpserver import HTTPServer
from tornado.wsgi import WSGIContainer

BASE_DIR = Path(__file__).resolve().parent
LIB_DIR = BASE_DIR / "lib"

#sys.path.insert(0, str(LIB_DIR))

from lib.api_lib import app

#sys.path.remove(str(LIB_DIR))

HOST = "127.0.0.1"
PORT = 5380
MAX_WORKERS = 8


async def main() -> None:
    logging.basicConfig(
        level=logging.INFO,
        format="%(asctime)s %(levelname)s %(name)s: %(message)s",
    )

    logger = logging.getLogger("f5backup.api")

    executor = ThreadPoolExecutor(
        max_workers=MAX_WORKERS,
        thread_name_prefix="f5backup-api",
    )

    container = WSGIContainer(
        app,
        executor=executor,
    )

    server = HTTPServer(container)
    server.listen(PORT, address=HOST)

    logger.info("F5 Backup API listening on http://%s:%d", HOST, PORT)

    try:
        await asyncio.Event().wait()
    finally:
        logger.info("Stopping F5 Backup API")
        server.stop()
        executor.shutdown(wait=True)


if __name__ == "__main__":
    try:
        asyncio.run(main())
    except KeyboardInterrupt:
        pass
